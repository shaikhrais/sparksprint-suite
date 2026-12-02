#!/usr/bin/env python3
"""Explicit bounded one-way adapter from browser scene to restricted renderer.
No private raster assets, network, font discovery or arbitrary fields accepted.
"""
import argparse
import json
import sys
from pathlib import Path
from PIL import Image, ImageDraw, ImageFont

# Same local, restricted renderer contract. Call its validator and texture renderer before output.
sys.path.insert(0, str(Path(__file__).resolve().parent.parent / "render"))
from renderer import Renderer, CompositionError, unique_object

FORMATS={"square":(1080,1080),"portrait":(1080,1350),"story":(1080,1920),"landscape":(1200,628)}
FIELDS={"format","bg","fg","accent","background","eyebrow","headline","description","font","weight","scale","cta","footerText","brandText","imageFit","layoutStyle","shape","shapeOpacity","margin","motion","easing","duration","entrance"}
TEXTS={"eyebrow":65,"headline":100,"description":190,"cta":36,"footerText":65,"brandText":45}
FONTS={"sans":Path("/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf"),"bold":Path("/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf")}
DRAW=ImageDraw.Draw(Image.new("RGB",(1,1)))

def require(cond,msg):
    if not cond: raise CompositionError(msg)

def exact(obj,keys,label):
    require(type(obj) is dict and set(obj)==keys,f"{label}: missing or unsupported fields")
def range_number(value,lo,hi,label,integer=False):
    require(type(value) in ((int,) if integer else (int,float)) and lo<=value<=hi,f"{label}: invalid bounded value")
def read_scene(path):
    with path.open("rb") as f: raw=f.read(131073)
    require(len(raw)<=131072,"Browser scene exceeds adapter limit. Private assets are unsupported; export an asset-free scene.")
    try: obj=json.loads(raw,object_pairs_hook=unique_object,parse_constant=lambda value: (_ for _ in ()).throw(CompositionError("Non-finite JSON number")))
    except (UnicodeDecodeError,json.JSONDecodeError,RecursionError) as e: raise CompositionError("Invalid scene JSON") from e
    return obj

def validate_scene(obj):
    exact(obj,{"schema","canvas","scene","assets"},"Browser scene")
    require(obj["schema"]=="sparksprint-creative-scene/1","Unsupported browser schema")
    exact(obj["assets"],{"logo","image"},"Assets")
    require(all(v is None for v in obj["assets"].values()),"Private raster/logo imports cannot be converted; use Browser PNG/JSON instead or explicitly remove the assets.")
    exact(obj["scene"],FIELDS,"Scene")
    s=obj["scene"]
    require(type(s["format"]) is str and (s["format"] in FORMATS or s["format"]=="custom"),"Unsupported format")
    exact(obj["canvas"],{"width","height"},"Canvas")
    w,h=obj["canvas"]["width"],obj["canvas"]["height"]
    require(type(w) is int and type(h) is int and 64<=w<=1920 and 64<=h<=1920 and w%2==0 and h%2==0 and w*h<=2073600,"Invalid bounded custom dimensions")
    require(s["format"]=="custom" or (w,h)==FORMATS[s["format"]],"Canvas dimensions do not match format")
    for c in ("bg","fg","accent"):
        require(isinstance(s[c],str) and len(s[c])==7 and s[c].startswith("#") and all(ch in "0123456789abcdefABCDEF" for ch in s[c][1:]),f"Invalid color {c}")
    for name,limit in TEXTS.items():
        t=s[name]
        require(type(t) is str and len(t)<=limit and all(32<=ord(ch)<=126 or ch in "\n\r" for ch in t),f"{name}: use bounded printable ASCII (no unsupported glyphs/control characters)")
    require(s["headline"].strip(),"Headline required")
    for k,v in {"background":"solid","font":"sans","layoutStyle":"center","shape":"none","easing":"linear"}.items():
        require(s[k]==v,f"{k}: choose {v} for the renderer subset (current choice is unsupported)")
    require(s["weight"] in ("400","700"),"Choose regular 400 or bold 700; medium and extra bold are not renderer fonts")
    require(s["motion"] in ("none","fade","slide"),"Use none, fade or slide; scaling is not parity-compatible")
    require(s["imageFit"] in ("cover","contain"),"Invalid image fit field")
    range_number(s["scale"],55,125,"Headline scale",True)
    range_number(s["shapeOpacity"],0,100,"Shape opacity",True)
    range_number(s["margin"],5,12,"Safe margin",True)
    range_number(s["duration"],2,10,"Renderer duration",True)
    range_number(s["entrance"],.3,2,"Entrance duration")
    return s,w,h

def text_bbox(text,size,font,spacing):
    f=ImageFont.truetype(str(FONTS[font]),size)
    l,t,r,b=DRAW.multiline_textbbox((0,0),text,font=f,spacing=spacing,align="center")
    return (r-l,b-t)
def wrap(text,size,font,width):
    f=ImageFont.truetype(str(FONTS[font]),size)
    words=text.split()
    lines=[]; line=""
    for word in words:
        if DRAW.textlength(word,font=f)>width:
            return None
        test=(line+" "+word).strip()
        if line and DRAW.textlength(test,font=f)>width: lines.append(line);line=word
        else: line=test
    if line: lines.append(line)
    return lines
def fitted(text,size,font,width,height,maxlines):
    if not text.strip(): return None
    for fs in range(max(8,round(size)),7,-1):
        lines=wrap(text,fs,font,width)
        if lines is None or len(lines)>maxlines: continue
        spacing=max(1,round(fs*.13))
        value="\n".join(lines)
        tw,th=text_bbox(value,fs,font,spacing)
        if tw<=width and th<=height:
            return value,fs,spacing,tw,max(1,th)
    raise CompositionError("Text does not fit supported renderer layout. Shorten the copy.")

def convert(obj):
    s,w,h=validate_scene(obj); unit=min(w,h)/1080
    require(min(w,h)>=320,"Custom renderer bridge requires 320 px minimum per side for readable text; browser exports remain available.")
    # Same semantic center arrangement as the browser: margin, header, rule, eyebrow,
    # headline, body, CTA, footer. Exact renderer fonts have different metrics.
    m=round(min(w,h)*s["margin"]/100); content=w-2*m; cw=round(content*.87)
    header=round(64*unit); rule=m+header+round(24*unit); y0=rule+round(max(26*unit,h*.038))
    end=h-m-round(44*unit); avail=end-y0; textmax=avail*.88
    frames=24*s["duration"]; enter=min(frames-1,round(s["entrance"]*24))
    layers=[{"id":"background","type":"gradient","top":s["bg"],"bottom":s["bg"]}]
    def animated(x,y,moving):
        t={"x":x,"y":y,"opacity":1,"scale":1}
        if not moving or s["motion"]=="none": return t,[]
        dy=round(80*unit) if s["motion"]=="slide" else 0
        return t,[{"frame":0,"easing":"linear","x":x,"y":y+dy,"opacity":0,"scale":1},
                  {"frame":enter,"easing":"linear",**t}]
    def rect(id,x,y,width,height,fill,radius=0,moving=False):
        width,height=max(1,round(width)),max(1,round(height))
        t,k=animated(round(x),round(y),moving)
        layers.append({"id":id,"type":"rect","width":width,"height":height,"fill":fill,"radius":min(round(radius),width//2,height//2),"transform":t,"keyframes":k})
    def layer_text(id,text,x,y,width,height,size,font,fill,align="left",moving=False,maxlines=4):
        if not text.strip():return 0
        fit=fitted(text,size,font,round(width),round(height),maxlines)
        value,fs,spacing,tw,th=fit
        t,k=animated(round(x),round(y),moving)
        layers.append({"id":id,"type":"text","width":round(width),"height":th,"text":value,"font":font,"size":fs,"fill":fill,"spacing":spacing,"align":align,"transform":t,"keyframes":k})
        return th
    def blend(color,base,alpha):
        rgb=lambda v:[int(v[i:i+2],16) for i in (1,3,5)]
        return "#"+''.join(f"{round(a*alpha+b*(1-alpha)):02x}" for a,b in zip(rgb(color),rgb(base)))
    # Decorative browser arrow is approximated by an abstract square brand marker.
    # Explicitly use same typed glyph: text within badge, local renderer font.
    rect("brand-badge",m,m,header,header,s["accent"],14*unit)
    layer_text("brand-arrow","↗",m,m+round(header*.13),header,header,header*.65,"bold",s["bg"],"center",maxlines=1)
    layer_text("brand-label",s["brandText"],m+header+round(16*unit),m+round(header*.24),content-header-round(20*unit),header,26*unit,"bold",s["fg"],maxlines=1)
    rect("header-rule",m,rule,content,2,blend(s["fg"],s["bg"],.24))
    x=round((w-cw)/2); y=y0+round(min(avail*.06,30*unit)); block_start=y; first_content=len(layers)
    y+=layer_text("eyebrow",s["eyebrow"],x,y,cw,50*unit,max(13,18*unit),"bold",s["accent"],"center",True,2)+round(21*unit)
    y+=layer_text("headline",s["headline"],x,y,cw,textmax*.43,s["scale"]*unit,"bold" if s["weight"]=="700" else "sans",s["fg"],"center",True,5)+round(22*unit)
    y+=layer_text("description",s["description"],x,y,cw,textmax*.25,max(19,31*unit),"sans",blend(s["fg"],s["bg"],.86),"center",True,4)+round(28*unit)
    if s["cta"].strip():
        fit=fitted(s["cta"],22*unit,"bold",cw-round(42*unit),55*unit,1)
        value,fs,spacing,tw,th=fit
        bw=tw+round(42*unit);bh=round(55*unit)
        require(y+bh<=end,"CTA overlaps footer in renderer layout; shorten content or reduce text size")
        bx=(w-bw)//2
        rect("cta-bg",bx,y,bw,bh,s["accent"],12*unit,True)
        layer_text("cta",value,bx,y+max(0,(bh-th)//2),bw,bh,fs,"bold",s["bg"],"center",True,1)
    block_layers=layers[first_content:]
    # The same centered-statement geometry in both modes. Exact text metrics
    # differ, so center from the actual renderer textures, not browser guesses.
    if block_layers:
        block_end=max(l["transform"]["y"]+l["height"] for l in block_layers)
        dy=round((avail-(block_end-block_start))/2+y0-block_start)
        for layer in block_layers:
            layer["transform"]["y"]+=dy
            for key in layer["keyframes"]: key["y"]+=dy
    rect("footer-rule",m,h-m-round(43*unit),content,2,blend(s["fg"],s["bg"],.22))
    fy=h-m-round(24*unit)
    layer_text("footer-url",s["footerText"],m,fy,content*.57,40*unit,18*unit,"sans",blend(s["fg"],s["bg"],.8),maxlines=1)
    layer_text("footer-studio","SPARKSPRINT  /  STUDIO",m+round(content*.58),fy,round(content*.42),40*unit,18*unit,"sans",blend(s["fg"],s["bg"],.8),"right",maxlines=1)
    comp={"version":1,"canvas":{"width":w,"height":h,"fps":24,"frames":frames},"poster_frame":frames-1,"layers":layers}
    Renderer(comp)  # validates schema, budgets, fixed fonts and actual text layout.
    return comp

def main():
    p=argparse.ArgumentParser(description=__doc__);p.add_argument("scene",type=Path);p.add_argument("output",type=Path)
    args=p.parse_args()
    try:
        require(args.output.resolve()!=args.scene.resolve(),"Output must differ from input")
        require(not args.output.exists(),"Output exists; choose a new path")
        comp=convert(read_scene(args.scene))
        with args.output.open("x",encoding="utf-8") as f:json.dump(comp,f,indent=2);f.write("\n")
        print("Renderer-compatible scene saved. Production font metrics differ from browser preview; review the rendered poster/movie before approval.")
    except (CompositionError,OSError,ValueError) as e:
        print("Adapter refused: "+str(e),file=sys.stderr);return 1
    return 0
if __name__=="__main__":raise SystemExit(main())
