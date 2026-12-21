"""Build installable WordPress release assets using only the Python standard library."""
import hashlib
import json
import re
import zipfile
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
manifest = json.loads((ROOT / 'release.json').read_text(encoding='utf-8'))
version = manifest['version']
if not re.fullmatch(r'\d+\.\d+\.\d+', version):
    raise SystemExit('Invalid release version')
output = ROOT / 'dist'
output.mkdir(exist_ok=True)
hashes = []
for component in manifest['components']:
    source = ROOT / component['directory']
    header = (source / component['header']).read_text(encoding='utf-8')
    match = re.search(r'^\s*\*?\s*Version:\s*(\S+)', header, re.M)
    if not match or match[1] != version:
        raise SystemExit('Version mismatch: ' + component['slug'])
    target = output / (component['slug'] + '.zip')
    with zipfile.ZipFile(target, 'w', compression=zipfile.ZIP_DEFLATED) as archive:
        for file in sorted(source.rglob('*')):
            if not file.is_file():
                continue
            relative = file.relative_to(source)
            if file.is_symlink() or (file.name.startswith('.') and file.name != '.htaccess') or file.suffix.lower() in {'.sql', '.log', '.zip', '.pem', '.key'} or file.name == 'wp-config.php':
                raise SystemExit('Unexpected release file: ' + str(relative))
            archive.write(file, (Path(component['slug']) / relative).as_posix())
    with zipfile.ZipFile(target) as archive:
        if archive.testzip() is not None:
            raise SystemExit('Corrupt archive')
        if component['slug'] + '/' + component['header'] not in archive.namelist():
            raise SystemExit('Missing WordPress header file')
    hashes.append(hashlib.sha256(target.read_bytes()).hexdigest() + '  ' + target.name)
    print(target.name + ': ' + str(target.stat().st_size) + ' bytes')
(output / 'SHA256SUMS.txt').write_text('\n'.join(hashes) + '\n', encoding='utf-8')
