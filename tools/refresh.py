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


def request(url, data=None, headers=None, timeout=32):
    req = urllib.request.Request(url, data=data, headers={
        'User-Agent': 'PremiumProxies/18.0', 'Accept': 'application/json', 'Cache-Control': 'no-cache', **(headers or {})})
    with urllib.request.build_opener(NoRedirect).open(req, timeout=timeout) as res:
        return json.load(res)


def stats():
    for attempt in range(2):
        try:
            return request(BASE + '?stats=1', timeout=9)
        except (OSError, ValueError):
            if attempt == 1:
                raise
            time.sleep(3 * (attempt + 1))


def recent(data, max_age=600):
    return (data.get('count', 0) > 0 and data['sync'].get('catalog') in ('direct', 'github', 'mirror')
            and 0 <= time.time() - data.get('last_update', 0) <= max_age)


def collect():
    # Build exclusively from the public provider. Never send a web server cache,
    # environment variables, workflow secrets or a repository checkout to PHP.
    path = Path('data/proxies.json')
    if path.exists():
        raise RuntimeError('Expected a clean checkout')
    result = subprocess.run(['php', 'update.php', '--force'], capture_output=True,
                            timeout=400, check=True)
    if json.loads(result.stdout)['status'] != 'updated':
        raise RuntimeError('Provider did not return a complete snapshot')
    return path.read_bytes()


def publish(body):
    # Only the provider's public listing is mirrored. No local cache or
    # credentials from the host are available in this clean runner.
    if not os.getenv('GITHUB_ACTIONS') or os.getenv('GITHUB_REF') != 'refs/heads/main':
        raise RuntimeError('Publishing only from the main workflow')
    def git(*args, data=None):
        return subprocess.check_output(['git', *args], input=data).decode().strip()
    branch = 'refs/heads/catalog'
    parent = []
    if git('ls-remote', 'origin', branch):
        git('fetch', '--depth=1', 'origin', branch)
        parent = ['-p', git('rev-parse', 'FETCH_HEAD')]
        if len(json.loads(body)) < len(json.loads(git('show','FETCH_HEAD:catalog.json')))/2:
            raise RuntimeError('Rejecting unexpected catalog size drop')
    blob = git('hash-object', '-w', '--stdin', data=body)
    tree = git('mktree', data=f'100644 blob {blob}\tcatalog.json\n'.encode())
    commit = git('-c', 'user.name=github-actions[bot]',
                 '-c', 'user.email=41898282+github-actions[bot]@users.noreply.github.com',
                 'commit-tree', tree, *parent, '-m', 'Update public ProxyBolt catalog')
    git('push', 'origin', commit+':'+branch)
    print('Published public listing for outbound-only hosts:', len(json.loads(body)))


def deliver(body):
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
    try:
        before = stats()
    except (OSError,ValueError):
        print('::warning::cPanel not reachable from this runner. Publishing for host-side retrieval.')
        publish(collect())
        return
    state = before['sync']
    print('cPanel catalog:', before['count'], 'version:', state.get('version', '<18'))
    if state.get('version', 0) < 18:
        print('::notice::Install the new cPanel ZIP. Preparing the public catalog.')
        publish(collect())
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
    body = collect()
    publish(body)
    try:
        deliver(body)
        after = stats()
    except (OSError,ValueError,RuntimeError):
        print('::warning::Signed delivery unavailable. Catalog published for host-side retrieval.')
        return
    if not recent(after, 1200):
        raise SystemExit('No fresh catalog confirmed')
    print('Verified catalog:', after['count'], after['sync']['catalog'])


if __name__ == '__main__':
    main()
