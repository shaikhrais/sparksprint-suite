"""Read back every exact exported file, independently decode proof frames and create QA sheet."""
from pathlib import Path
import hashlib
import json
import shutil
import subprocess
from PIL import Image, ImageDraw, ImageFont
from renderer import ROOT, FONTS, load, Renderer, sha, verify_static, verify_video, verify_gif

def video_samples(path,c):
    ffmpeg=shutil.which("ffmpeg")
    assert ffmpeg
    final=c["frames"]-1
    # Only validated bounded integers are interpolated into the fixed select expression.
    raw=subprocess.run([ffmpeg,"-nostdin","-v","error","-protocol_whitelist","file,pipe","-i",str(path),
                        "-vf",f"select='eq(n,0)+eq(n,{final})'","-fps_mode","passthrough",
                        "-f","rawvideo","-pix_fmt","rgb24","pipe:1"],capture_output=True,check=True,timeout=60).stdout
    size=c["width"]*c["height"]*3
    assert len(raw)==size*2
    return [Image.frombytes("RGB",(c["width"],c["height"]),raw[:size]),Image.frombytes("RGB",(c["width"],c["height"]),raw[size:])]

def fit(im,w,h):
    image=im.copy(); image.thumbnail((w,h),Image.Resampling.LANCZOS); return image

def main():
    root=ROOT/"matrix"
    aggregate=json.loads((root/"format-size-manifest.json").read_text())
    verified=[];rows=[];optional=[]
    for rec in aggregate["layouts"]:
        folder=root/rec["layout"]
        source=folder/"composition.json";comp=load(source);c=comp["canvas"]
        assert sha(source)==rec["source_exact_sha256"] and c==rec["canvas"]
        manifest=json.loads((folder/"manifest.json").read_text())
        renderer=Renderer(comp)
        poster=renderer.frame(comp["poster_frame"])
        for fmt,item in manifest["exports"].items():
            path=folder/item["file"]
            assert path.stat().st_size==item["bytes"] and sha(path)==item["sha256"]
            if fmt in ("png","jpeg","webp"): details=verify_static(path,fmt,poster)
            elif fmt=="gif":
                details=verify_gif(path,c)
                assert details["distinct_decoded_frames"]>1
                with Image.open(path) as gif:
                    gif.seek(gif.n_frames-1)
                    optional.append(("GIF last decoded",gif.convert("RGB")))
            else:
                details=verify_video(path,c,"vp9" if fmt=="webm" else "h264")
                frames=video_samples(path,c)
                assert frames[0].tobytes()!=frames[1].tobytes()
                details["first_last_decoded_distinct"]=True
                details["decoded_first_rgb_sha256"]=hashlib.sha256(frames[0].tobytes()).hexdigest()
                details["decoded_final_rgb_sha256"]=hashlib.sha256(frames[1].tobytes()).hexdigest()
                if fmt=="mp4":
                    with Image.open(folder/"poster.png") as p:rows.append((rec["layout"],c,p.convert("RGB"),frames[1]))
                else:optional.append(("WebM last decoded",frames[1]))
            verified.append({"layout":rec["layout"],"format":fmt,"sha256_match":True,"bytes_match":True,**details})
    assert len(verified)==aggregate["file_count"]
    tilew,tileh=240,246;gap=20;label=32
    sheet=Image.new("RGB",(2*tilew+3*gap, len(rows)*(tileh+label+gap)+gap),"#13203A")
    draw=ImageDraw.Draw(sheet);font=ImageFont.truetype(str(FONTS["bold"]),14)
    for index,(name,c,p,v) in enumerate(rows):
        y=gap+index*(tileh+label+gap)
        for col,(caption,im) in enumerate([(f"{name.title()} PNG",p),("MP4 final decoded",v)]):
            x=gap+col*(tilew+gap)
            draw.text((x,y),caption+f" · {c['width']}×{c['height']}",font=font,fill="#FFFFFF")
            sample=fit(im,tilew,tileh)
            sheet.paste(sample,(x+(tilew-sample.width)//2,y+label+(tileh-sample.height)//2))
    sheet.save(root/"size-output-contact-sheet.png",compress_level=9)
    if optional:
        sheet=Image.new("RGB",(len(optional)*(480+gap)+gap,310),"#13203A")
        draw=ImageDraw.Draw(sheet)
        for i,(name,img) in enumerate(optional):
            x=gap+i*(480+gap);draw.text((x,10),name+" · Exact landscape",font=font,fill="#FFFFFF")
            sample=fit(img,480,270);sheet.paste(sample,(x,38))
        sheet.save(root/"optional-formats-contact-sheet.png",compress_level=9)
    result={"verified_count":len(verified),"all_sha256_and_dimensions_match":True,"all_mp4_and_webm_first_last_frames_distinct":True,
            "records":verified,"publication_status":"offline; not published"}
    (root/"verification.json").write_text(json.dumps(result,indent=2)+"\n")
    print(f"Independent readback: {len(verified)} files; exact dimensions and SHA-256 verified.")

if __name__=="__main__":main()
