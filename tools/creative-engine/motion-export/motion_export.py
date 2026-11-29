"""Offline motion converter: exact explicitly approved local WebM -> MP4 and GIF."""
import argparse
import hashlib
import json
import math
import os
from pathlib import Path
import re
from fractions import Fraction
import stat
import subprocess
import tempfile

MAX_BYTES = 32 * 1024 * 1024
MAX_DURATION = 15
MAX_SIDE = 1920
MAX_PIXELS = 1920 * 1080
FPS = 15
TIMEOUT = 90


def run(program, args):
    return subprocess.run([program, *args], check=True, timeout=TIMEOUT,
                          stdout=subprocess.PIPE, stderr=subprocess.PIPE,
                          stdin=subprocess.DEVNULL).stdout


def probe(file, input_format=None):
    out = run("ffprobe", ["-v", "error", "-protocol_whitelist", "file,pipe",
                        * (["-f", input_format] if input_format else []),
                        "-show_entries", "format=format_name,duration:stream=codec_type,codec_name,width,height,pix_fmt,avg_frame_rate",
                        "-of", "json", str(file)])
    result = json.loads(out)
    if len(result.get("streams", [])) != 1:
        raise ValueError("Exactly one video stream (no audio or other streams) required")
    video = result["streams"][0]
    if video.get("codec_type") != "video":
        raise ValueError("Video stream required")
    duration = float(result["format"]["duration"])
    if not math.isfinite(duration) or duration <= 0 or duration > MAX_DURATION + .25:
        raise ValueError("Unacceptable measured duration")
    return dict(format=result["format"]["format_name"], codec=video["codec_name"],
                width=video["width"], height=video["height"], pixel_format=video.get("pix_fmt"),
                duration=duration, average_frame_rate=video.get("avg_frame_rate", "0/0"))


def sha(file):
    with file.open("rb") as f:
        return hashlib.file_digest(f, "sha256").hexdigest()


def copy_exact(source, dest, expected):
    # Read an ordinary local file only. Independently hash the copied bytes to bind approval.
    p = Path(source)
    if "://" in str(source) or p.suffix.lower() != ".webm":
        raise ValueError("Local .webm file required")
    flags = os.O_RDONLY | getattr(os, "O_NOFOLLOW", 0) | getattr(os, "O_NONBLOCK", 0)
    with os.fdopen(os.open(p, flags), "rb") as f, dest.open("xb") as target:
        metadata = os.fstat(f.fileno())
        if not stat.S_ISREG(metadata.st_mode) or not 0 < metadata.st_size <= MAX_BYTES:
            raise ValueError("Input must be a bounded regular file")
        remaining = MAX_BYTES + 1
        while remaining:
            data = f.read(min(1024 * 1024, remaining))
            if not data:
                break
            target.write(data)
            remaining -= len(data)
        if remaining == 0:
            raise ValueError("Input grew beyond size limit")
    if sha(dest) != expected:
        raise ValueError("Approved source SHA-256 does not match")


def ffmpeg(args):
    return run("ffmpeg", ["-hide_banner", "-loglevel", "error", "-xerror", "-nostdin",
                          "-threads", "2", "-max_alloc", "134217728", "-protocol_whitelist", "file,pipe", *args])


def verify_output(file, format_name, codec, width, height, seconds):
    meta = probe(file)
    if format_name not in meta["format"].split(",") or meta["codec"] != codec:
        raise ValueError("Unexpected output format or codec")
    if (meta["width"], meta["height"]) != (width, height):
        raise ValueError("Unexpected output dimensions")
    if abs(meta["duration"] - seconds) > .25:
        raise ValueError("Unexpected output duration")
    if file.stat().st_size <= 0 or file.stat().st_size > MAX_BYTES:
        raise ValueError("Output outside size limits")
    if codec == "h264" and meta["pixel_format"] != "yuv420p":
        raise ValueError("Expected yuv420p MP4")
    # Actual full decode of the finalized file; no external URI or playback.
    ffmpeg(["-i", str(file), "-map", "0:v:0", "-f", "null", "-"])
    return dict(meta, file=file.name, bytes=file.stat().st_size, sha256=sha(file))


def convert(source, destination, expected_sha, width, height, duration):
    if not isinstance(expected_sha, str) or not re.fullmatch("[a-f0-9]{64}", expected_sha):
        raise ValueError("A lowercase exact approved SHA-256 is required")
    if not all(type(n) is int and 64 <= n <= MAX_SIDE and n % 2 == 0 for n in (width, height)) or width * height > MAX_PIXELS:
        raise ValueError("Even bounded dimensions required")
    if not isinstance(duration, (float, int)) or not math.isfinite(duration) or not .5 <= duration <= MAX_DURATION:
        raise ValueError("Duration outside approved bounds")
    target = Path(destination).absolute()
    if target.exists() or target.is_symlink():
        raise FileExistsError("Destination must be new")
    target.parent.mkdir(parents=True, exist_ok=True)
    # Temporary scratch and output are siblings of final target; no visible partial manifest.
    with tempfile.TemporaryDirectory(prefix=".motion-export-", dir=target.parent) as temporary:
        temp = Path(temporary)
        incoming = temp / "approved.webm"
        out = temp / "result"
        out.mkdir(mode=0o700)
        copy_exact(source, incoming, expected_sha)
        source_meta = probe(incoming, "matroska")
        if not {"webm", "matroska"}.intersection(source_meta["format"].split(",")) or source_meta["codec"] not in ("vp8", "vp9", "av1"):
            raise ValueError("Unsupported WebM format/codec")
        if (source_meta["width"], source_meta["height"]) != (width, height) or abs(source_meta["duration"] - duration) > .15:
            raise ValueError("Observed dimensions or duration differ from approval")
        try:
            rate = Fraction(source_meta["average_frame_rate"])
        except (ValueError, ZeroDivisionError) as exc:
            raise ValueError("Source frame rate unavailable") from exc
        if not 1 <= rate <= 60:
            raise ValueError("Source average frame rate outside bounds")
        # A bounded full decode verifies actual input before transcoding.
        ffmpeg(["-f", "matroska", "-i", str(incoming), "-map", "0:v:0", "-t", str(MAX_DURATION + .25), "-f", "null", "-"])
        mp4 = out / "motion.mp4"
        gif = out / "motion.gif"
        common = ["-f", "matroska", "-i", str(incoming), "-map", "0:v:0", "-an", "-sn", "-dn", "-map_metadata", "-1", "-t", str(duration)]
        ffmpeg(common + ["-vf", f"fps={FPS}", "-c:v", "libx264", "-pix_fmt", "yuv420p", "-preset", "fast", "-movflags", "+faststart",
                          "-threads", "2", "-fs", str(MAX_BYTES), str(mp4)])
        ffmpeg(common + ["-filter_complex_threads", "2", "-vf", f"fps={FPS},split[a][b];[a]palettegen=stats_mode=diff[p];[b][p]paletteuse=dither=bayer",
                          "-loop", "0", "-fs", str(MAX_BYTES), str(gif)])
        mp4_meta = verify_output(mp4, "mp4", "h264", width, height, duration)
        gif_meta = verify_output(gif, "gif", "gif", width, height, duration)
        manifest = {"schema": "sparksprint.offline-motion-export/1", "source": dict(source_meta, sha256=expected_sha, bytes=incoming.stat().st_size),
                    "requested": {"width": width, "height": height, "duration": duration, "fps": FPS},
                    "exports": [mp4_meta, dict(gif_meta, note="GIF palette quantization, limited colors, silent, looping")],
                    "status": "offline_verified_exports", "publication_authorized": False}
        (out / "manifest.json").write_text(json.dumps(manifest, indent=2) + "\n", encoding="utf-8")
        if target.exists() or target.is_symlink():
            raise FileExistsError("Destination already exists")
        os.rename(out, target)
        return manifest


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("source")
    parser.add_argument("destination")
    parser.add_argument("--approved-sha256", required=True)
    parser.add_argument("--width", type=int, required=True)
    parser.add_argument("--height", type=int, required=True)
    parser.add_argument("--duration", type=float, required=True)
    a = parser.parse_args()
    print(json.dumps(convert(a.source, a.destination, a.approved_sha256, a.width, a.height, a.duration), indent=2))


if __name__ == "__main__":
    main()
