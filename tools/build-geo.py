"""Rebuild the local DB-IP Lite indexes from an official .csv.gz and its CSV SHA1.

Run with Python 3 from a checkout. No network access or Python on the web host is needed.
"""
import gzip
import hashlib
import ipaddress
import re
import sys
from pathlib import Path

def build(source, checksum):
    out = Path(__file__).resolve().parents[1] / 'lib' / 'geo'
    out.mkdir(parents=True, exist_ok=True)
    digest = hashlib.sha1()
    for size in (4, 16):
        previous = None
        next_start = 0
        data = bytearray()

        def emit(start, country):
            nonlocal previous
            if previous != country:
                data.extend(start.to_bytes(size, 'big'))
                data.extend(country.encode('ascii'))
                previous = country

        with gzip.open(source, 'rb') as rows:
            for line in rows:
                if size == 4:
                    digest.update(line)
                lo, hi, country = line.decode('ascii').strip().split(',')
                if (':' in lo) != (size == 16):
                    continue
                start = ipaddress.ip_address(lo)
                end = ipaddress.ip_address(hi)
                if start.version != end.version or int(start) < next_start or start > end:
                    raise ValueError('Unsorted or invalid input')
                if not re.fullmatch('[A-Z]{2}', country):
                    raise ValueError('Invalid country')
                if int(start) > next_start:
                    emit(next_start, 'zz')
                emit(int(start), country.lower())
                next_start = int(end) + 1
        if not data or digest.hexdigest() != checksum.lower():
            raise ValueError('Check the SHA1 for the uncompressed CSV on db-ip.com')
        if next_start < 1 << (size*8):
            emit(next_start, 'zz')
        path = out / ('v4.bin' if size == 4 else 'v6.bin')
        path.write_bytes(data)
        print(path.name, len(data)//(size+2), 'ranges')

if __name__ == '__main__':
    build(*sys.argv[1:])
