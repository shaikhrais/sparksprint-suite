# Offline motion export proof
This standalone development script deliberately has no server integration, upload, scheduling, social publishing, network lookup or account handling. Only locally generated files explicitly approved by their exact SHA-256, dimensions and duration are intended. Never run on unsolicited/third-party media. It uses FFmpeg and FFprobe with fixed subprocess arguments (no shell), local file/pipe protocols, private scratch, bounded inputs, codecs, duration, pixel dimensions, average frame rate, bytes and process timeout. It is not a hostile-file sandbox.

Install Python 3.11+ and FFmpeg/FFprobe with libx264, GIF palettegen/paletteuse, VP8/VP9 decoders and libvpx-vp9 for the synthetic fixture. On Ubuntu CI: `sudo apt-get update && sudo apt-get install -y ffmpeg`.

## Reproduce
```sh
cd tools/creative-engine/motion-export
python3 -m unittest -v test_motion_export.py
```
Tests create a deterministic synthetic video pattern locally, compute its exact approved SHA, verify actual MP4 and GIF output bytes and dimensions, and reject mismatched approval before creating the destination. 

For an explicitly approved local WebM generated in the native creative studio, provide its already-approved hash and expected dimensions/duration:
```sh
python3 motion_export.py ./approved.webm ./new-output-dir --approved-sha256 APPROVED_64_LOWERCASE_HEX --width 320 --height 240 --duration 2
```
The sample argument is a placeholder, not an authorization. Never compute a new hash to silently accept changed content.

Input: exactly one video stream (VP8/VP9/AV1), no audio or side streams; even dimensions 64–1920 each and at most 2,073,600 pixels, measured average frame rate 1–60, 0.5–15 seconds expected duration, up to 32 MiB. Outputs retain exact dimensions, 15 fps, silent H.264/yuv420p MP4 and looping GIF (limited color palette; quantization expected). Output measured duration tolerance is 0.25 s; input observed duration tolerance is 0.15 s. Both output files must pass actual decode and format/dimension/duration checks before their hashes and verified metadata are written in the manifest. A new destination only appears after successful verification; failures leave no publishable manifest. Output status is offline verified exports, expressly not authorization to publish. No live platform compatibility guarantee, no production worker.

## Private local render queue
`render_queue.py` adds a bounded, private job spool for a trusted local operator. An explicit spec binds opaque business/creative references, exact revision, approval fingerprint, source SHA-256, width, height and duration in milliseconds. The queue copies and verifies the local WebM before accepting it; duplicate specs return the same job. Run explicitly with the exact approval fingerprint; interrupted jobs can resume from existing verified output, with a maximum of three attempts. A withdrawn job is held and prior verified files are retained locally. Output hashes and manifest are rechecked on readback; changed assets fail closed.

This is only an offline workflow and does not prove a real customer approval, expose a WordPress endpoint, run a production daemon or publish anything. A production worker requires dedicated isolated media storage/runtime, authorization integration, quotas and verified deployment. Test with `python3 -m unittest -v test_render_queue.py`.
