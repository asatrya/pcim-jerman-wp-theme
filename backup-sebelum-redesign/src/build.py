# Menyusun index.html dari template.html dan lambang.png
import base64,re,json,pathlib
from terjemahan import ROWS
d=pathlib.Path(__file__).parent
t=(d/'template.html').read_text()
def sign(m):
    return (f'<div class="sign" style="{m[1]}"><div class="bar">{m[2]}</div><div class="tab"><svg viewBox="0 0 130 60" preserveAspectRatio="none" aria-hidden="true">'
     '<path d="M0 60C62 60 58 0 130 0V60Z" fill="#fff"/></svg><span>muhammadiyah.de</span></div></div>')
t=re.sub(r'@@SIGN\|(.*?)\|(.*?)@@',sign,t)
t=t.replace('@@STAR@@',base64.b64encode((d/'lambang.png').read_bytes()).decode())
t=t.replace('@@DE@@',json.dumps({a:b for a,b,_ in ROWS},ensure_ascii=False).replace('</','<\\/'))
(d.parent/'terjemahan-jerman-inggris.md').write_text('# Teks Jerman dan terjemahan Inggris\n\n| Deutsch | English | Indonesia |\n|---|---|---|\n'+''.join(f'| {b} | {c} | {a} |\n' for a,b,c in ROWS))
(d.parent/'index.html').write_text(t)
