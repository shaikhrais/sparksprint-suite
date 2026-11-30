#!/usr/bin/env python3
"""Original agency-owned fictional demonstration; no external files or network."""
from pathlib import Path
from PIL import Image,ImageDraw,ImageFont
import hashlib, math, subprocess, sys

W=H=720; FPS=15; SECONDS=6
target=Path(sys.argv[1]).resolve()
if target.exists():raise SystemExit('Use a new local output directory')
target.mkdir(parents=True)
webm=target/'sparksprint-concept.webm'
font_dir=Path('/usr/share/fonts/truetype/dejavu')
def font(size,heavy=False):
    return ImageFont.truetype(str(font_dir/('DejaVuSans-Bold.ttf' if heavy else 'DejaVuSans.ttf')),size)
fonts={n:font(n,n in (23,36,52)) for n in (16,19,23,26,36,52)}
bg=Image.new('RGB',(W,H)); d=ImageDraw.Draw(bg)
for y in range(H):
    t=y/(H-1);d.line((0,y,W,y),fill=tuple(round(a+(b-a)*t) for a,b in zip((20,19,56),(43,28,102))))
def ease(t):return 1-(1-max(0,min(1,t)))**3
stages=[('01','Website','A clear offer and an easy inquiry'),('02','Social media','Content that sends people back'),('03','Lead capture','Follow up with measurable intent')]
cmd=['ffmpeg','-hide_banner','-loglevel','error','-nostdin','-f','rawvideo','-pix_fmt','rgb24','-s',f'{W}x{H}','-r',str(FPS),'-i','pipe:0','-an','-c:v','libvpx-vp9','-deadline','realtime','-cpu-used','5','-pix_fmt','yuv420p','-crf','28','-b:v','0',str(webm)]
proc=subprocess.Popen(cmd,stdin=subprocess.PIPE)
for i in range(FPS*SECONDS):
    t=i/FPS; im=bg.copy(); dr=ImageDraw.Draw(im)
    dr.rounded_rectangle((32,32,688,688),radius=30,outline=(80,72,145),width=2)
    dr.rounded_rectangle((52,51,179,87),radius=18,fill=(70,50,218)); dr.text((65,58),'SPARKSPRINT',font=fonts[16],fill='white')
    dr.text((52,110),'The connected',font=fonts[52],fill='white');dr.text((52,171),'growth journey',font=fonts[52],fill='white')
    dr.text((54,243),'A strong website is only the first step.',font=fonts[19],fill=(182,182,214))
    for j,(num,title,subtitle) in enumerate(stages):
        y=298+j*105; phase=ease((t-(j*.9+.3))/.7);shift=int(55*(1-phase))
        tone=(65,50,115) if phase<.98 else (51,40,100)
        dr.rounded_rectangle((54+shift,y,666,y+87),radius=16,fill=tone,outline=(94,78,164),width=1)
        dr.rounded_rectangle((67+shift,y+16,124+shift,y+72),radius=14,fill=(70,50,218) if phase>.5 else (72,66,125))
        dr.text((78+shift,y+30),num,font=fonts[23],fill='white')
        dr.text((144+shift,y+11),title,font=fonts[26],fill='white')
        dr.text((146+shift,y+50),subtitle,font=fonts[16],fill=(197,194,224))
        if phase>.98:dr.ellipse((625,y+34,645,y+54),fill=(6,217,250))
    dr.text((54,642),'Build first. Measure next. Advertise wisely.',font=fonts[19],fill=(6,217,250))
    dr.text((54,668),'sparkSprint.ca  •  concept demonstration',font=fonts[16],fill=(177,175,204))
    proc.stdin.write(im.tobytes())
proc.stdin.close()
if proc.wait()!=0:raise SystemExit('WebM generation failed')
sha=hashlib.sha256(webm.read_bytes()).hexdigest()
subprocess.run([sys.executable,str(Path(__file__).with_name('motion_export.py')),str(webm),str(target/'verified'), '--approved-sha256',sha,'--width',str(W),'--height',str(H),'--duration',str(SECONDS)],check=True)
print('Generated original concept motion with verified MP4 and GIF.')
