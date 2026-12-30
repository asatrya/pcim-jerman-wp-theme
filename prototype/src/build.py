# Builds index.html from template.html and emblem.png
import base64,re,json,pathlib,html
from translations import ROWS
from gallery import PHOTOS
d=pathlib.Path(__file__).parent
t=(d/'template.html').read_text()
def sign(m):
    return (f'<div class="sign" style="{m[1]}"><div class="bar">{m[2]}</div><div class="tab"><svg viewBox="0 0 130 60" preserveAspectRatio="none" aria-hidden="true">'
     '<path d="M0 60C62 60 58 0 130 0V60Z" fill="#fff"/></svg><span>muhammadiyah.de</span></div></div>')
t=re.sub(r'@@SIGN\|(.*?)\|(.*?)@@',sign,t)
def figure(f,c):
    assert (d.parent/'gallery'/f).is_file(),f'Photo missing: gallery/{f}'
    c=html.escape(c)
    return f'<figure><a href="gallery/{f}"><img src="gallery/{f}" loading="lazy" alt="{c}"></a><figcaption>{c}</figcaption></figure>'
t=t.replace('@@GALLERY@@','\n'.join(figure(f,c) for f,c,_,_ in sorted(PHOTOS,reverse=True)))
ROWS=list(dict.fromkeys(ROWS+[x[1:] for x in PHOTOS]))
t=t.replace('@@STAR@@',base64.b64encode((d/'emblem.png').read_bytes()).decode())
t=t.replace('@@TEXTS@@',json.dumps({a:[b,c] for a,b,c in ROWS},ensure_ascii=False).replace('</','<\\/'))
(d.parent/'german-english-translations.md').write_text('# Teks Jerman dan terjemahan Inggris\n\n| Deutsch | English | Indonesia |\n|---|---|---|\n'+''.join(f'| {b} | {c} | {a} |\n' for a,b,c in ROWS))
(d.parent/'index.html').write_text(t)
