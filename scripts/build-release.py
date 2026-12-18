#!/usr/bin/env python3
"""Build a clean installable release ZIP with a stable plugin directory."""
from pathlib import Path
from zipfile import ZipFile, ZIP_DEFLATED
import hashlib
import re
import sys

root = Path(__file__).resolve().parent.parent
source = root / 'shades-booking-connector'
header = (source / 'shades-booking-connector.php').read_text()
version = re.search(r'\* Version: ([0-9.]+)', header).group(1)
constant = re.search(r"const VERSION = '([0-9.]+)'", header).group(1)
if constant != version:
    raise SystemExit('Plugin header and VERSION constant must match')
if len(sys.argv) > 1 and sys.argv[1].removeprefix('v') != version:
    raise SystemExit('Tag does not match plugin version ' + version)
out = root / 'dist'
out.mkdir(exist_ok=True)
target = out / 'shades-booking-connector.zip'
with ZipFile(target, 'w', ZIP_DEFLATED) as archive:
    for file in sorted(source.rglob('*')):
        if file.is_file() and file.suffix in ('.php', '.js', '.css', '.html', '.md', '.txt'):
            archive.write(file, file.relative_to(root))
with ZipFile(target) as archive:
    assert archive.testzip() is None
digest = hashlib.sha256(target.read_bytes()).hexdigest()
(out / 'SHA256SUMS.txt').write_text(digest + '  ' + target.name + '\n')
print('Built ' + str(target) + ' (' + version + ')')
