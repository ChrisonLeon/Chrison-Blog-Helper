#!/usr/bin/env python3
"""Manually build release candidates from clean public source; never deploy."""
from pathlib import Path
from zipfile import ZipFile, ZipInfo, ZIP_DEFLATED
from hashlib import sha256
import stat
root=Path(__file__).resolve().parents[1]
manifest=root/'SOURCE-SHA256SUMS'
if not manifest.is_file(): raise SystemExit('Run only inside the reviewed public-source snapshot, not the private development workspace.')
reviewed={}
for line in manifest.read_text().splitlines():
    h,n=line.split('  ',1)
    p=root/n
    if Path(n).is_absolute() or '..' in Path(n).parts or p.is_symlink() or not p.is_file() or sha256(p.read_bytes()).hexdigest()!=h:
        raise SystemExit('Reviewed source differs: '+n)
    reviewed[n]=h
out=root/'dist'/'public-build'
out.mkdir(parents=True,exist_ok=False)
products={
    'Chrison-Blog-Helper-Server-2027.0.1.zip':('server','server'),
    'BlogHelper-Typecho-2027.0.2.zip':('blog-connectors/typecho/BlogHelper','BlogHelper'),
    'BlogHelper-WordPress-2027.0.1.zip':('blog-connectors/wordpress/blog-helper','blog-helper'),
}
for name,(src,prefix) in products.items():
    files={}
    for p in sorted((root/src).rglob('*')):
        if p.is_symlink(): raise SystemExit(f'Symlink rejected: {p}')
        if not p.is_file(): continue
        if p.relative_to(root).as_posix() not in reviewed: continue
        n=prefix+'/'+p.relative_to(root/src).as_posix()
        if any(x in p.relative_to(root/src).parts for x in ('.DS_Store','.git','.env','__pycache__')) or n.endswith(('.log','.sql','.bak','.old','.pem','.key')): continue
        if n in ('server/cbh-config.php','server/config.php','server/deploy/bt-plan-b-backup.sh','server/deploy/nginx.bt-protection.conf.example'): continue
        if n.startswith('server/storage/') and n!='server/storage/.htaccess': continue
        if n.startswith('server/uploads/') and n not in ('server/uploads/.htaccess','server/uploads/index.html'): continue
        if n.startswith('server/deploy/secrets/'): continue
        files[n]=p.read_bytes()
    if prefix=='server':
        for n in ('docs/API.md','docs/DEPLOYMENT.md','docs/PUBLIC-RELEASE-2027.0.1.md','docs/PUBLIC-COMPATIBILITY.md','CHANGELOG.md'):
            files[n]=(root/n).read_bytes()
    with ZipFile(out/name,'w',ZIP_DEFLATED,compresslevel=9) as z:
        for n,b in sorted(files.items()):
            i=ZipInfo(n,(2026,12,26,0,0,0));i.create_system=3;i.external_attr=(0o100644<<16);i.compress_type=ZIP_DEFLATED;z.writestr(i,b)
    with ZipFile(out/name) as z: assert z.testzip() is None
(out/'SHA256SUMS').write_text(''.join(f'{sha256((out/n).read_bytes()).hexdigest()}  {n}\n' for n in products))
print('Release candidates only:',out)
