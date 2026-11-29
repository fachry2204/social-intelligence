"""Package application source and built assets; never package local credentials/data."""
from pathlib import Path
from zipfile import ZipFile, ZIP_DEFLATED
import json

root = Path(__file__).resolve().parent.parent
manifest = root / 'public/build/manifest.json'
if not manifest.is_file():
    raise SystemExit('Run npm ci and npm run build before packaging.')
json.loads(manifest.read_text(encoding='utf-8'))
files = []
for directory in ['app', 'config', 'resources', 'routes', 'public/build']:
    files.extend(p for p in (root / directory).rglob('*') if p.is_file())
for directory in ['database/migrations', 'database/seeders', 'database/factories']:
    files.extend(p for p in (root / directory).rglob('*.php') if p.is_file())
for relative in ['artisan', 'composer.json', 'composer.lock', 'package.json', 'package-lock.json',
                 'vite.config.js', 'tailwind.config.js', 'postcss.config.js', '.htaccess',
                 'bootstrap/app.php', 'bootstrap/providers.php', 'public/.htaccess',
                 'public/index.php', 'public/favicon.ico', 'public/robots.txt',
                 'infra/hosting.env.example', 'docs/HOSTING.md', 'docs/openapi.json',
                 'docs/REAL_DATA_SETUP.md']:
    path = root / relative
    if path.is_file():
        files.append(path)
output = root / 'dist/osint-hosting-source.zip'
output.parent.mkdir(exist_ok=True)
with ZipFile(output, 'w', ZIP_DEFLATED) as archive:
    for path in sorted(set(files)):
        archive.write(path, path.relative_to(root).as_posix())
    for directory in ['bootstrap/cache', 'storage/app/private', 'storage/app/public',
                      'storage/framework/cache/data', 'storage/framework/sessions',
                      'storage/framework/views', 'storage/logs']:
        archive.writestr(directory + '/.gitignore', '*\n!.gitignore\n')
with ZipFile(output) as archive:
    names = archive.namelist()
    assert '.env' not in names
    assert not any(n.startswith(('vendor/', 'node_modules/')) or n.endswith(('.sqlite', '.log', '.key', '.crt')) for n in names)
print(f'{output}: {len(names)} entries. No local .env, tokens, database or logs included.')
