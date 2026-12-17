"""Refresh matora.ir without requiring an outbound connection from cPanel."""
import hashlib
import json
import os
from pathlib import Path
import subprocess
import time
import urllib.parse
import urllib.request
import urllib.error

BASE = 'https://matora.ir/proxy/api.php'
DELIVERY = BASE + '?delivery=1'


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args):
        return None


def request(url, data=None, headers=None):
    req = urllib.request.Request(url, data=data, headers={
        'User-Agent': 'PremiumProxies/18.0', 'Accept': 'application/json', 'Cache-Control': 'no-cache', **(headers or {})})
    with urllib.request.build_opener(NoRedirect).open(req, timeout=32) as res:
        return json.load(res)


def stats():
    for attempt in range(3):
        try:
            return request(BASE + '?stats=1')
        except (OSError, ValueError):
            if attempt == 2:
                raise
            time.sleep(3 * (attempt + 1))


def recent(data, max_age=600):
    return (data.get('count', 0) > 0 and data['sync'].get('catalog') in ('direct', 'github')
            and 0 <= time.time() - data.get('last_update', 0) <= max_age)


def deliver():
    # Build exclusively from the public provider. Never send a web server cache,
    # environment variables, workflow secrets or a repository checkout to PHP.
    path = Path('data/proxies.json')
    if path.exists():
        raise RuntimeError('Expected a clean checkout')
    result = subprocess.run(['php', 'update.php', '--force'], capture_output=True,
                            timeout=400, check=True)
    if json.loads(result.stdout)['status'] != 'updated':
        raise RuntimeError('Provider did not return a complete snapshot')
    body = path.read_bytes()
    aud = DELIVERY + '#' + hashlib.sha256(body).hexdigest()
    token_url = os.environ['ACTIONS_ID_TOKEN_REQUEST_URL']
    token_url += ('&' if '?' in token_url else '?') + urllib.parse.urlencode({'audience': aud})
    token = request(token_url, headers={
        'Authorization': 'Bearer ' + os.environ['ACTIONS_ID_TOKEN_REQUEST_TOKEN']})['value']
    for attempt in range(6):
        try:
            result = request(DELIVERY, body, {
                'Content-Type': 'application/json', 'X-Catalog-Proof': token})
            if result.get('status') in ('updated', 'cached'):
                return
            break
        except urllib.error.HTTPError as ex:
            if ex.code != 409:
                raise
            time.sleep(3)
    raise RuntimeError('Upload not accepted')


def main():
    before = stats()
    state = before['sync']
    print('cPanel catalog:', before['count'], 'version:', state.get('version', '<18'))
    if state.get('version', 0) < 18:
        print('::notice::Install the v18 cPanel ZIP before enabling signed delivery.')
        return
    if not state['writable']:
        raise SystemExit('The PHP data directory is not writable')
    if not state['web_enabled']:
        print('Cron-only mode: no web refresh requested.')
        return
    if recent(before):
        print('Snapshot is fresh.')
        return
    # Prefer the normal host when available. Stop on rate limits, respecting
    # the provider cooldown. Use delivery if the host cannot download directly.
    if state.get('https') != 'none' and not state.get('retry_after'):
        deadline = time.monotonic() + 300
        while time.monotonic() < deadline:
            try:
                reply = request(BASE+'?mode=auto', b'', {'X-Catalog-Refresh': '1'})
            except (OSError, ValueError):
                break
            status = reply.get('status')
            if status in ('updated', 'cached') and recent(stats(), 1200):
                print('Confirmed direct refresh:', reply['count'])
                return
            if status == 'limited':
                print('Source cooldown. Deferring to next run.')
                return
            if status not in ('partial', 'busy'):
                break
            time.sleep(4 if status == 'busy' else 1)
    if state.get('retry_after', 0) > 60 and state.get('https') != 'none':
        print('Provider cooldown active.')
        return
    deliver()
    after = stats()
    if not recent(after, 1200):
        raise SystemExit('No fresh catalog confirmed')
    print('Verified catalog:', after['count'], after['sync']['catalog'])


if __name__ == '__main__':
    main()
