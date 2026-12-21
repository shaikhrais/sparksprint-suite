"""Render exact validated adapter compositions, without changing a single dimension or layer.
Copies source JSON byte-for-byte for repeatability; no external media or provider APIs.
"""
from pathlib import Path
import csv
import hashlib
import json
import shutil
from renderer import ROOT, load, export, sha, available_formats

SOURCES={
    "square":"renderer-safe-composition.json",
    "portrait":"renderer-safe-portrait-composition.json",
    "story":"renderer-safe-story-composition.json",
    "landscape":"renderer-safe-landscape-composition.json",
    "custom":"renderer-safe-custom-composition.json",
}
BASE=("png","jpeg","webp","mp4")

def main():
    support=available_formats()
    if not all(support[k] for k in BASE):raise RuntimeError("One of the required base codecs is missing")
    matrix=ROOT/"matrix"
    matrix.mkdir(exist_ok=True)
    source_dir=ROOT.parent/"prototype"
    rows=[];layout_records=[]
    for layout,filename in SOURCES.items():
        source=source_dir/filename
        output=matrix/layout
        output.mkdir(exist_ok=True)
        source_path=output/"composition.json"
        shutil.copyfile(source,source_path)
        if source.read_bytes()!=source_path.read_bytes():raise RuntimeError("Adapter source copy differs")
        comp=load(source_path)
        formats=BASE+tuple(k for k in ("webm","gif") if layout=="landscape" and support[k])
        print(f"{layout}: {comp['canvas']['width']}×{comp['canvas']['height']} {formats}",flush=True)
        result=export(comp,output,formats)
        for kind,record in result["exports"].items():
            rows.append({"layout":layout,"format":kind,"filename":f"{layout}/{record['file']}",
                         "width":record["width"],"height":record["height"],"bytes":record["bytes"],
                         "sha256":record["sha256"],"frames":record.get("decoded_frames",record.get("frames",1)),
                         "duration_seconds":record.get("duration_seconds",""),"codec":record.get("codec",record.get("decoded_format","")),
                         "pixel_exact":record.get("pixel_exact",""),"note":record.get("note","")})
        layout_records.append({"layout":layout,"source_adapter_filename":filename,"source_exact_sha256":sha(source_path),
                               "canonical_composition_sha256":result["composition_sha256"],"canvas":result["canvas"],
                               "formats":list(formats),"manifest":f"{layout}/manifest.json"})
    result={"publication_status":"offline local examples; not published",
            "source":"exact adapter-produced JSON copied unchanged; no scaling, resizing or reflow",
            "codec_support":support,"layout_count":len(layout_records),"file_count":len(rows),
            "optional_formats":"WebM and GIF demonstrated on landscape example if locally supported; GIF bounded budget and palette/timing limitations. No unrequested resize.",
            "layouts":layout_records,"files":rows}
    (matrix/"format-size-manifest.json").write_text(json.dumps(result,indent=2)+"\n")
    with (matrix/"format-size-manifest.csv").open("w",newline="") as fp:
        writer=csv.DictWriter(fp,fieldnames=list(rows[0]))
        writer.writeheader();writer.writerows(rows)
    print(f"Verified output matrix: {len(layout_records)} layouts, {len(rows)} exported files",flush=True)

if __name__=="__main__":main()
