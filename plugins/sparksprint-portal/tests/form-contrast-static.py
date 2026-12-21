from pathlib import Path
root=Path(__file__).resolve().parents[1]/'assets'
def luminance(h):
    rgb=[int(h[i:i+2],16)/255 for i in (0,2,4)]
    rgb=[v/12.92 if v<.04045 else ((v+.055)/1.055)**2.4 for v in rgb]
    return sum(v*w for v,w in zip(rgb,(.2126,.7152,.0722)))
def contrast(a,b):
    x,y=sorted((luminance(a),luminance(b)))
    return (y+.05)/(x+.05)
for name,scope in [('design-system.css','.ss-portal .ss-portal__workspace-content'),('backend-ui.css','body.ss-backend-ui #wpbody-content .wrap'),('portal.css','.ss-portal .ss-portal__login-simple')]:
    css=(root/name).read_text()
    block=css.split('/* Shared high-contrast form controls;')[1]
    assert scope+' :is(input' in block
    for marker in ['#64748b','#162438','#475569','::placeholder','outline:2px solid #4632da','not([type=hidden])','fieldset','font-weight:650']:
        assert marker in block, (name,marker)
for fg in ('162438','1e293b','475569'):
    assert contrast(fg,'ffffff')>=4.5
assert contrast('64748b','ffffff')>=3
print('Shared form contrast and scoped controls verified')
