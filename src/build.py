# Menyusun index.html dari template.html dan lambang.png
import base64,re,json,pathlib,html
from terjemahan import ROWS
from galeri import FOTO
d=pathlib.Path(__file__).parent
t=(d/'template.html').read_text()
def sign(m):
    return (f'<div class="sign" style="{m[1]}"><div class="bar">{m[2]}</div><div class="tab"><svg viewBox="0 0 130 60" preserveAspectRatio="none" aria-hidden="true">'
     '<path d="M0 60C62 60 58 0 130 0V60Z" fill="#fff"/></svg><span>muhammadiyah.de</span></div></div>')
t=re.sub(r'@@SIGN\|(.*?)\|(.*?)@@',sign,t)
def figure(f,c):
    assert (d.parent/'galeri'/f).is_file(),f'Foto tidak ada: galeri/{f}'
    c=html.escape(c)
    return f'<figure><a href="galeri/{f}"><img src="galeri/{f}" loading="lazy" alt="{c}"></a><figcaption>{c}</figcaption></figure>'
t=t.replace('@@GALERI@@','\n'.join(figure(f,c) for f,c,_,_ in sorted(FOTO,reverse=True)))
ROWS=list(dict.fromkeys(ROWS+[x[1:] for x in FOTO]))
t=t.replace('@@STAR@@',base64.b64encode((d/'lambang.png').read_bytes()).decode())
t=t.replace('@@TEKS@@',json.dumps({a:[b,c] for a,b,c in ROWS},ensure_ascii=False).replace('</','<\\/'))
(d.parent/'terjemahan-jerman-inggris.md').write_text('# Teks Jerman dan terjemahan Inggris\n\n| Deutsch | English | Indonesia |\n|---|---|---|\n'+''.join(f'| {b} | {c} | {a} |\n' for a,b,c in ROWS))
(d.parent/'index.html').write_text(t)
