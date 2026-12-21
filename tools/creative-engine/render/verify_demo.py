"""Decode the real output and produce visual QA from actual MP4 frames, not source substitutes."""
import hashlib
import json
from pathlib import Path
import shutil
import subprocess
from PIL import Image, ImageDraw, ImageFont
from renderer import ROOT, FONTS, load, Renderer, sha, verify_video

def main():
    directory=ROOT/"demo"
    doc=load(ROOT/"example-composition.json")
    m=json.loads((directory/"manifest.json").read_text())
    video=directory/"animation.mp4";poster=directory/"poster.png"
    assert m["poster_sha256"]==sha(poster) and m["animation_sha256"]==sha(video)
    assert verify_video(video,doc["canvas"])==m["video"]
    with Image.open(poster) as p:
        assert p.size==(doc["canvas"]["width"],doc["canvas"]["height"]) and p.format=="PNG"
        assert p.tobytes()==Renderer(doc).frame(doc["poster_frame"]).tobytes()
    ffmpeg=shutil.which("ffmpeg")
    assert ffmpeg
    width,height=doc["canvas"]["width"],doc["canvas"]["height"]
    samples=(0,48,96,144,191)
    hashes={};images=[]
    # select uses constant internally generated frame list, not composition-derived filter strings
    filt="select='eq(n,0)+eq(n,48)+eq(n,96)+eq(n,144)+eq(n,191)'"
    run=subprocess.run([ffmpeg,"-nostdin","-v","error","-protocol_whitelist","file,pipe","-i",str(video),
                        "-vf",filt,"-fps_mode","passthrough","-f","rawvideo","-pix_fmt","rgb24","pipe:1"],
                       capture_output=True,check=True,timeout=30)
    size=width*height*3
    assert len(run.stdout)==size*len(samples)
    for i,n in enumerate(samples):
        raw=run.stdout[i*size:(i+1)*size]
        hashes[str(n)]=hashlib.sha256(raw).hexdigest()
        images.append(Image.frombytes("RGB",(width,height),raw))
    assert len(set(hashes.values()))==len(samples),"decoded frames must change"
    thumb=300;pad=22;label_height=37;cols=3;rows=2
    sheet=Image.new("RGB",(cols*thumb+(cols+1)*pad,rows*(thumb+label_height)+(rows+1)*pad),"#101B33")
    draw=ImageDraw.Draw(sheet)
    font=ImageFont.truetype(str(FONTS["bold"]),16)
    for i,(n,im) in enumerate(zip(samples,images)):
        x=pad+(i%cols)*(thumb+pad);y=pad+(i//cols)*(thumb+label_height+pad)
        draw.text((x,y),f"DECODED  ·  {n/doc['canvas']['fps']:.2f}s",fill="#FFFFFF",font=font)
        sheet.paste(im.resize((thumb,thumb),Image.Resampling.LANCZOS),(x,y+label_height))
    x=pad+2*(thumb+pad); y=pad+1*(thumb+label_height+pad)
    draw.text((x,y),"EXPORTED POSTER",fill="#FFFFFF",font=font)
    with Image.open(poster) as im:sheet.paste(im.resize((thumb,thumb),Image.Resampling.LANCZOS),(x,y+label_height))
    sheet.save(directory/"decoded-contact-sheet.png",compress_level=9)
    result={"sha256_match":True,"poster_pixels_match_source":True,"decoded_frames":len(samples),"decoded_sample_rgb_sha256":hashes,
            "all_samples_distinct":True,"decoded_video":m["video"],"visual_review":"Inspect decoded-contact-sheet.png; no provider upload performed"}
    (directory/"verification.json").write_text(json.dumps(result,indent=2)+"\n")
    print(json.dumps(result,indent=2))

if __name__=="__main__":main()
