#!/usr/bin/env python3
"""Local deterministic, bounded motion-composition proof-of-concept. No scripts or remote media."""
from __future__ import annotations
import argparse
import hashlib
import io
import json
import math
import os
from pathlib import Path
import shutil
import subprocess
import tempfile
from typing import Any

from PIL import Image, ImageDraw, ImageFont, ImageChops, ImageStat, ImageSequence, features

ROOT = Path(__file__).resolve().parent
MAX_JSON_BYTES = 128 * 1024
MAX_LAYER_PIXELS = 4_500_000
ASSETS = {
    "sparksprint-agency-logo": (
        ROOT / "assets" / "sparksprint-agency-logo.png",
        "3daf4716d16e5d9ea6c323441855b8f880579cbc3372092060a59c4054ce2341",
    ),
}
FONTS = {
    "sans": Path("/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf"),
    "bold": Path("/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf"),
}


class CompositionError(ValueError):
    pass


def reject(msg: str) -> None:
    raise CompositionError(msg)


def exact(obj: Any, required: set[str], optional: set[str] | None = None, label="object") -> None:
    if not isinstance(obj, dict) or not required <= obj.keys() or obj.keys() - required - (optional or set()):
        reject(f"{label}: missing or unsupported fields")


def integer(x, low, high, label):
    if type(x) is not int or not low <= x <= high:
        reject(f"{label}: expected integer from {low} to {high}")
    return x


def number(x, low, high, label):
    if type(x) not in (int, float) or not low <= x <= high or not math.isfinite(x):
        reject(f"{label}: expected finite value from {low} to {high}")
    return x


def color(s, label):
    if not isinstance(s, str) or len(s) != 7 or not s.startswith("#") or any(c not in "0123456789abcdefABCDEF" for c in s[1:]):
        reject(f"{label}: expected #RRGGBB")
    return tuple(int(s[n:n+2], 16) for n in (1, 3, 5))


def unique_object(pairs):
    out = {}
    for k, v in pairs:
        if k in out:
            reject("Duplicate JSON key")
        out[k] = v
    return out


def load(path: Path) -> dict:
    with path.open("rb") as f:
        raw = f.read(MAX_JSON_BYTES + 1)
    if len(raw) > MAX_JSON_BYTES:
        reject("JSON exceeds bounded 128 KiB input")
    try:
        obj = json.loads(raw, object_pairs_hook=unique_object,
                         parse_constant=lambda _s: reject("Non-finite JSON number"),
                         parse_int=lambda v: int(v) if len(v)<=12 else reject("Excessive integer precision"))
    except (UnicodeError, json.JSONDecodeError, RecursionError) as exc:
        raise CompositionError("Invalid composition JSON") from exc
    validate(obj)
    return obj


def transform(k, w, h, label, frame_count=None):
    fields = {"x", "y", "opacity", "scale"}
    exact(k, fields | ({"frame", "easing"} if frame_count is not None else set()), label=label)
    number(k["x"], -w, 2*w, label + ".x")
    number(k["y"], -h, 2*h, label + ".y")
    number(k["opacity"], 0, 1, label + ".opacity")
    number(k["scale"], .1, 1.5, label + ".scale")
    if frame_count is not None:
        integer(k["frame"], 0, frame_count-1, label + ".frame")
        if k["easing"] not in ("linear", "smooth"):
            reject(label + ": unsupported interpolation")


def validate(comp: dict) -> None:
    exact(comp, {"version", "canvas", "poster_frame", "layers"}, label="composition")
    integer(comp["version"], 1, 1, "version")
    canvas = comp["canvas"]
    exact(canvas, {"width", "height", "fps", "frames"}, label="canvas")
    w = integer(canvas["width"], 64, 1920, "width")
    h = integer(canvas["height"], 64, 1920, "height")
    fps = integer(canvas["fps"], 1, 30, "fps")
    frames = integer(canvas["frames"], 1, min(300, fps*10), "frames")
    if w % 2 or h % 2 or w*h > 2_073_600:
        reject("Canvas must use even dimensions and at most 2,073,600 pixels")
    integer(comp["poster_frame"], 0, frames-1, "poster_frame")
    layers = comp["layers"]
    if not isinstance(layers, list) or not 1 <= len(layers) <= 32:
        reject("Expected 1–32 ordered layers")
    ids, total_pixels = set(), 0
    for idx, item in enumerate(layers):
        label = f"layer[{idx}]"
        if not isinstance(item, dict):
            reject(label + ": expected object")
        layer_id = item.get("id")
        if not isinstance(layer_id, str) or not 1 <= len(layer_id) <= 32 or not all(c.isascii() and (c.isalnum() or c in "_-") for c in layer_id) or layer_id in ids:
            reject(label + ": invalid/duplicate ID")
        ids.add(layer_id)
        kind = item.get("type")
        if idx == 0:
            exact(item, {"id", "type", "top", "bottom"}, label=label)
            if kind != "gradient":
                reject("First layer must be a gradient background")
            color(item["top"], label+".top"); color(item["bottom"], label+".bottom")
            continue
        common = {"id", "type", "width", "height", "transform", "keyframes"}
        fields = {
            "rect": {"fill", "radius"}, "ellipse": {"fill"},
            "text": {"text", "font", "size", "fill", "spacing", "align"},
            "logo": {"asset"},
        }
        if not isinstance(kind, str) or kind not in fields:
            reject(label+": unsupported layer type")
        exact(item, common | fields[kind], label=label)
        lw = integer(item["width"], 1, w, label+".width")
        lh = integer(item["height"], 1, h, label+".height")
        total_pixels += lw*lh
        if total_pixels > MAX_LAYER_PIXELS:
            reject("Layer texture total exceeds bounded pixel budget")
        transform(item["transform"], w, h, label+".transform")
        ks = item["keyframes"]
        if not isinstance(ks, list) or len(ks) > 16:
            reject(label+": invalid keyframe array")
        last = -1
        for n, k in enumerate(ks):
            transform(k, w, h, f"{label}.keyframes[{n}]", frames)
            if k["frame"] <= last or (n == 0 and k["frame"] != 0):
                reject(label+": keyframes must begin at frame 0 and strictly increase")
            last = k["frame"]
        if kind in ("rect", "ellipse", "text"):
            color(item["fill"], label+".fill")
        if kind == "rect":
            integer(item["radius"], 0, min(lw,lh)//2, label+".radius")
        if kind == "text":
            t=item["text"]
            if not isinstance(t,str) or not 1<=len(t)<=240 or t.count("\n")>4 or any((ord(c)<32 and c!="\n") or 0xD800<=ord(c)<=0xDFFF for c in t):
                reject(label+": invalid bounded text")
            if not isinstance(item["font"],str) or item["font"] not in FONTS:
                reject(label+": unsupported font")
            integer(item["size"], 8, 180, label+".size")
            integer(item["spacing"], 0, 60, label+".spacing")
            if item["align"] not in ("left","center","right"):
                reject(label+": unsupported alignment")
        if kind=="logo" and (not isinstance(item["asset"],str) or item["asset"] not in ASSETS):
            reject(label+": unsupported local asset id")


def transform_at(layer: dict, frame: int) -> tuple[float,float,float,float]:
    keys=layer["keyframes"]
    values=("x","y","opacity","scale")
    if not keys:
        return tuple(layer["transform"][k] for k in values)
    if frame <= keys[0]["frame"]:
        return tuple(keys[0][k] for k in values)
    for a,b in zip(keys,keys[1:]):
        if frame<=b["frame"]:
            t=(frame-a["frame"])/(b["frame"]-a["frame"])
            if b["easing"]=="smooth":
                t=t*t*(3-2*t)
            return tuple(a[k]+t*(b[k]-a[k]) for k in values)
    return tuple(keys[-1][k] for k in values)


def asset(asset_id: str) -> Image.Image:
    path, expected=ASSETS[asset_id]
    raw=path.read_bytes()
    if len(raw)>512_000 or hashlib.sha256(raw).hexdigest()!=expected:
        reject("Approved agency asset is missing or changed")
    with Image.open(io.BytesIO(raw)) as im:
        if im.format!="PNG" or im.width*im.height>1_000_000 or getattr(im,"n_frames",1)!=1:
            reject("Approved asset is not bounded static PNG")
        return im.convert("RGBA")


def gradient(w,h,top,bottom):
    a,b=color(top,"top"),color(bottom,"bottom")
    strip=Image.new("RGB",(1,h))
    strip.putdata([tuple(round(a[i]+(b[i]-a[i])*y/max(1,h-1)) for i in range(3)) for y in range(h)])
    return strip.resize((w,h),Image.Resampling.NEAREST).convert("RGBA")


def texture(item):
    w,h=item["width"],item["height"]
    kind=item["type"]
    result=Image.new("RGBA",(w,h),(0,0,0,0))
    if kind in ("ellipse","rect"):
        # 2x supersampling for clean geometric edges.
        high=Image.new("RGBA",(w*2,h*2),(0,0,0,0))
        d=ImageDraw.Draw(high)
        fill=color(item["fill"],"fill")+(255,)
        bounds=(0,0,w*2-1,h*2-1)
        if kind=="ellipse": d.ellipse(bounds,fill=fill)
        else: d.rounded_rectangle(bounds,radius=item["radius"]*2,fill=fill)
        return high.resize((w,h),Image.Resampling.LANCZOS)
    if kind=="logo":
        pic=asset(item["asset"])
        pic.thumbnail((w,h),Image.Resampling.LANCZOS)
        result.alpha_composite(pic,((w-pic.width)//2,(h-pic.height)//2))
        return result
    fpath=FONTS[item["font"]]
    if not fpath.is_file():
        reject("Required allowlisted local font is absent")
    font=ImageFont.truetype(str(fpath),item["size"])
    d=ImageDraw.Draw(result)
    box=d.multiline_textbbox((0,0),item["text"],font=font,spacing=item["spacing"],align=item["align"])
    tw,th=box[2]-box[0],box[3]-box[1]
    if tw>w or th>h:
        reject(f"Text overflows layer '{item['id']}' ({tw}x{th} > {w}x{h})")
    horizontal={"left":0,"center":(w-tw)//2,"right":w-tw}[item["align"]]
    d.multiline_text((horizontal-box[0],-box[1]),item["text"],font=font,spacing=item["spacing"],align=item["align"],fill=color(item["fill"],"fill")+(255,))
    return result


def composite(canvas, art, x,y):
    # Explicit clipping keeps off-canvas layers bounded; no giant interim bitmap.
    left,top=max(0,x),max(0,y)
    right,bottom=min(canvas.width,x+art.width),min(canvas.height,y+art.height)
    if right<=left or bottom<=top:
        return
    canvas.alpha_composite(art.crop((left-x,top-y,right-x,bottom-y)),(left,top))


class Renderer:
    def __init__(self, comp):
        validate(comp)
        self.comp=comp
        c=comp["canvas"]; bg=comp["layers"][0]
        self.bg=gradient(c["width"],c["height"],bg["top"],bg["bottom"])
        self.textures=[(l,texture(l)) for l in comp["layers"][1:]]

    def frame(self,n):
        integer(n,0,self.comp["canvas"]["frames"]-1,"frame")
        result=self.bg.copy()
        for layer,base in self.textures:
            x,y,alpha,scale=transform_at(layer,n)
            if alpha<=0: continue
            im=base if scale==1 else base.resize((max(1,round(base.width*scale)),max(1,round(base.height*scale))),Image.Resampling.LANCZOS)
            if alpha<1:
                im=im.copy()
                im.putalpha(im.getchannel("A").point([round(v*alpha) for v in range(256)]))
            composite(result,im,round(x),round(y))
        return result.convert("RGB")


def sha(path):
    h=hashlib.sha256()
    with path.open("rb") as f:
        for chunk in iter(lambda:f.read(1024*1024),b""): h.update(chunk)
    return h.hexdigest()


EXPORT_NAMES={"png":"poster.png","jpeg":"poster.jpg","webp":"poster.webp","mp4":"animation.mp4","webm":"animation.webm","gif":"animation.gif"}


def available_formats():
    support={"png":True,"jpeg":bool(features.check("jpg")),"webp":bool(features.check("webp")),
             "mp4":False,"webm":False,"gif":False}
    ffmpeg=shutil.which("ffmpeg")
    ffprobe=shutil.which("ffprobe")
    if ffmpeg and ffprobe:
        enc=subprocess.run([ffmpeg,"-hide_banner","-encoders"],capture_output=True,text=True,check=True,timeout=10).stdout
        names={line.split()[1] for line in enc.splitlines() if len(line.split())>=2 and line.split()[0].startswith("V")}
        support.update({"mp4":"libx264" in names,"webm":"libvpx-vp9" in names,"gif":"gif" in names})
    return support


def requested_formats(values):
    if isinstance(values,str): values=values.split(",")
    if not isinstance(values,(tuple,list)) or not values:
        reject("Choose one or more explicit export formats")
    values=tuple(values)
    if any(not isinstance(v,str) or v not in EXPORT_NAMES for v in values) or len(set(values))!=len(values):
        reject("Unsupported or duplicate export format")
    return values


def verify_video(path,canvas,codec="h264"):
    ffprobe=shutil.which("ffprobe")
    if not ffprobe: reject("ffprobe is required for output verification")
    result=subprocess.run([ffprobe,"-v","error","-protocol_whitelist","file","-count_frames","-show_streams","-show_format","-of","json",str(path)],check=True,capture_output=True,timeout=60)
    info=json.loads(result.stdout)
    streams=info["streams"]
    if len(streams)!=1 or streams[0]["codec_type"]!="video": reject("Unexpected output tracks")
    v=streams[0]
    if (v["width"],v["height"],v["codec_name"],v["pix_fmt"],int(v["nb_read_frames"])) != (canvas["width"],canvas["height"],codec,"yuv420p",canvas["frames"]):
        reject("Decoded video failed exact dimensions/frame verification")
    if v["r_frame_rate"]!=f"{canvas['fps']}/1" or abs(float(info["format"]["duration"])-canvas["frames"]/canvas["fps"])>.03:
        reject("Decoded video timing mismatch")
    return {"width":v["width"],"height":v["height"],"codec":v["codec_name"],"pixel_format":v["pix_fmt"],"frames":int(v["nb_read_frames"]),"fps":canvas["fps"],"duration_seconds":float(info["format"]["duration"]),"audio_tracks":0}


def verify_static(path,kind,poster):
    with Image.open(path) as im:
        if im.format!=kind.upper() or im.size!=poster.size or getattr(im,"n_frames",1)!=1:
            reject("Decoded still did not match requested format and exact canvas")
        actual=im.convert("RGB")
        difference=ImageStat.Stat(ImageChops.difference(actual,poster)).mean
        mean=sum(difference)/3
        if kind in ("png","webp") and actual.tobytes()!=poster.tobytes():
            reject("Lossless poster failed source pixel equality")
        if kind=="jpeg" and mean>10:
            reject("JPEG poster exceeded internal visual quality tolerance")
    return {"width":poster.width,"height":poster.height,"decoded_format":kind.upper(),"frames":1,
            "pixel_exact":kind in ("png","webp"),"mean_abs_channel_difference":round(mean,4),
            "note":"JPEG is lossy." if kind=="jpeg" else "Lossless decoded poster matches source pixels."}


def verify_gif(path,canvas):
    # GIF duration is quantized to centiseconds; identical frames may legally be merged.
    hashes=[];total=0;count=0
    with Image.open(path) as im:
        if im.format!="GIF" or im.size!=(canvas["width"],canvas["height"]): reject("GIF dimensions/format mismatch")
        for fr in ImageSequence.Iterator(im):
            count+=1;total+=int(fr.info.get("duration",0))
            hashes.append(hashlib.sha256(fr.convert("RGB").tobytes()).hexdigest())
        looping=im.info.get("loop")
    target=canvas["frames"]/canvas["fps"]
    if not count or count>canvas["frames"] or abs(total/1000-target)>.1:
        reject("GIF decoded duration/frame structure mismatch")
    return {"width":canvas["width"],"height":canvas["height"],"decoded_format":"GIF","decoded_frames":count,
            "source_frames":canvas["frames"],"source_fps":canvas["fps"],"duration_seconds":total/1000,
            "distinct_decoded_frames":len(set(hashes)),"loop":looping,
            "note":"GIF is palette-limited (256 colours), silent, centisecond-timed; duplicate frames may merge. Use MP4 for higher fidelity."}


def encode_animation(kind,renderer,path,sample_hashes):
    c=renderer.comp["canvas"];fps=c["fps"]
    ffmpeg=shutil.which("ffmpeg")
    if not ffmpeg: reject("FFmpeg is required for animation export")
    base=[ffmpeg,"-nostdin","-hide_banner","-loglevel","error","-protocol_whitelist","pipe,file",
                 "-f","rawvideo","-pixel_format","rgb24","-video_size",f"{c['width']}x{c['height']}","-framerate",str(fps),
                 "-i","pipe:0","-an"]
    if kind=="mp4":
        args=["-c:v","libx264","-preset","medium","-crf","20","-pix_fmt","yuv420p",
              "-threads","1","-fflags","+bitexact","-flags:v","+bitexact","-map_metadata","-1","-movflags","+faststart"]
    elif kind=="webm":
        args=["-c:v","libvpx-vp9","-crf","31","-b:v","0","-deadline","good","-cpu-used","4","-pix_fmt","yuv420p",
              "-threads","1","-row-mt","0","-fflags","+bitexact","-flags:v","+bitexact","-map_metadata","-1"]
    else:
        # Internal constant format conversion; GIF is deliberately basic rather than falsely claiming MP4 visual fidelity.
        args=["-vf","format=rgb8","-c:v","gif","-loop","0","-threads","1","-map_metadata","-1",
              "-final_delay",str(max(1,round(100/fps)))]
    samples=sorted({0,c["frames"]//4,c["frames"]//2,3*c["frames"]//4,c["frames"]-1})
    with subprocess.Popen(base+args+["-y",str(path)],stdin=subprocess.PIPE,stdout=subprocess.DEVNULL) as proc:
        try:
            for n in range(c["frames"]):
                raw=renderer.frame(n).tobytes()
                if n in samples:
                    actual=hashlib.sha256(raw).hexdigest()
                    if str(n) in sample_hashes and sample_hashes[str(n)]!=actual:
                        reject("Repeated rendering produced different source pixels")
                    sample_hashes[str(n)]=actual
                proc.stdin.write(raw)
            proc.stdin.close()
            if proc.wait(timeout=180): reject("FFmpeg export failed")
        except BaseException:
            proc.kill()
            proc.wait()
            raise
    return verify_gif(path,c) if kind=="gif" else verify_video(path,c,"vp9" if kind=="webm" else "h264")


def export(comp,out:Path,formats=("png","mp4")):
    formats=requested_formats(formats)
    support=available_formats()
    for name in formats:
        if not support[name]: reject(f"Requested export '{name}' codec is unavailable; no substitution")
    # Validate exact source geometry even for static-only export. No automatic resize/reflow.
    renderer=Renderer(comp)
    c=comp["canvas"]
    if "gif" in formats and (c["width"]*c["height"]*c["frames"]>140_000_000):
        reject("GIF exceeds optional render budget; choose a separately composed smaller/shorter canvas")
    out.mkdir(parents=True,exist_ok=True)
    with tempfile.TemporaryDirectory(dir=out,prefix=".render-") as temp:
        tmp=Path(temp)
        poster=renderer.frame(comp["poster_frame"])
        sample_hashes={}
        exported={}
        for kind in formats:
            path=tmp/EXPORT_NAMES[kind]
            if kind=="png":
                poster.save(path,format="PNG",compress_level=9)
                details=verify_static(path,kind,poster)
            elif kind=="jpeg":
                poster.save(path,format="JPEG",quality=93,subsampling=0,optimize=True)
                details=verify_static(path,kind,poster)
            elif kind=="webp":
                poster.save(path,format="WEBP",lossless=True,method=6)
                details=verify_static(path,kind,poster)
            else:
                details=encode_animation(kind,renderer,path,sample_hashes)
            exported[kind]={"file":path.name,"bytes":path.stat().st_size,"sha256":sha(path),**details}
        manifest={
            "composition_sha256":hashlib.sha256(json.dumps(comp,sort_keys=True,separators=(",",":"),ensure_ascii=False).encode()).hexdigest(),
            "canvas":dict(c),
            "poster_frame":comp["poster_frame"],
            "exports":exported,
            "requested_formats":list(formats),
            "local_codec_support":support,
            "rendered_sample_rgb_sha256":sample_hashes,
            "agency_logo_sha256":ASSETS["sparksprint-agency-logo"][1],
            "font_sha256":{k:sha(v) for k,v in FONTS.items()},
            "tool_versions":{"pillow":Image.__version__},
            "publication_status":"local demo; not published",
        }
        ffmpeg=shutil.which("ffmpeg")
        if ffmpeg:
            manifest["tool_versions"]["ffmpeg"]=subprocess.run([ffmpeg,"-version"],check=True,capture_output=True,text=True,timeout=10).stdout.splitlines()[0]
        # Backward-compatible manifest fields for earlier exact PNG/MP4 demo verification.
        if "png" in exported: manifest["poster_sha256"]=exported["png"]["sha256"]
        if "mp4" in exported:
            manifest["animation_sha256"]=exported["mp4"]["sha256"]
            manifest["video"]={k:exported["mp4"][k] for k in ("width","height","codec","pixel_format","frames","fps","duration_seconds","audio_tracks")}
        meta=tmp/"manifest.json";meta.write_text(json.dumps(manifest,indent=2)+"\n")
        for file in [tmp/EXPORT_NAMES[k] for k in formats]+[meta]: os.replace(file,out/file.name)
    return manifest

def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument("composition",type=Path)
    p.add_argument("--output-dir",required=True,type=Path,help="Operator-selected local output folder (poster.png, animation.mp4, manifest.json)")
    p.add_argument("--formats",default="png,mp4",help="Explicit comma-separated format names: png,jpeg,webp,mp4,webm,gif. No implied resize.")
    args=p.parse_args()
    try:
        manifest=export(load(args.composition),args.output_dir,args.formats)
    except (CompositionError,OSError,subprocess.SubprocessError) as exc:
        p.exit(1,f"Render failed: {exc}\n")
    print(json.dumps(manifest,indent=2))


if __name__=="__main__":
    main()
