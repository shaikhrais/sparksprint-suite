# SparkSprint Creative Studio — offline prototype

Open **index.html** directly in a modern desktop or mobile Chromium/Firefox/Safari browser. No installation, web server, account, analytics or external network dependency. The prototype keeps all edits and assets in tab memory.

## Included
- Four illustrative canvas presets (social square, portrait, vertical Stories/Reels and landscape), plus custom even dimensions 64–1920 px per side up to 2,073,600 pixels. These are design presets, not verified platform specifications.
- Background, foreground, accent color; solid, gradient and stripe textures.
- Editable eyebrow, headline, message, CTA, footer and brand label; local typeface selection, font weight and size.
- Local logo and artwork image input; 4 MB each, PNG/JPEG/WebP, decoded image bounds up to 4096 px.
- Split, center and stacked layouts; orbit/grid/angular accents, opacity and safe margin.
- Motion entrance (slide/fade/scale/none), three easing choices, preview duration, entrance duration, scrub and play.
- Full-resolution static PNG export at the final frame, feature-detected JPEG/WebP (strict encoder MIME checks; no disguised PNG fallback), and Browser scene JSON including user-selected local raster bytes.
- Portable HTML5 replay embeds exact escaped scene JSON and local raster bytes. It opens offline at the final static poster; play/scrub are user-controlled, no autoplay, and reduced-motion preference is respected.
- Optional real-time WebM capture uses browser canvas captureStream and MediaRecorder only if supported; a failed encoder downloads nothing. Keep the tab visible while recording, review actual timing; no audio.
- JSON and HTML replay are private when they contain client assets. The template contains only original fictional agency demonstration text and abstract funnel artwork.

## Explicit renderer bridge
The Browser scene JSON export uses **sparksprint-creative-scene/1**. Use the visible **Apply renderer-safe style** button to select the supported appearance, then export Browser scene JSON and explicitly convert it:

```sh
python prototype/adapter.py your-browser-scene.json your-renderer-composition.json
```

Run from the creative-engine directory with Python and Pillow in the same environment as `render/renderer.py`. Output is the renderer's strict version-1 composition schema, with its own 24 FPS canvas and validated layers/keyframes. The conversion actually instantiates the renderer to verify the schema, fixed font paths, layer area budget and exact text bounds. It refuses existing output paths, unknown fields, invalid dimensions, malformed JSON, private imported raster/logo data, unsupported fonts/styles, text outside the restricted character set and excessive duration. It never silently deletes unsupported data. Browser UI announces compatibility and does not remove imported assets automatically; removing them is an explicit choice.

Supported bridge: all four composer dimensions and custom even dimensions with 320 px minimum per side (readable renderer text) within the same total pixel bound; solid background, foreground and accent colors; centered text, brand label, CTA and footer; regular or bold local sans font; safe margin and size; no decorative shapes; no motion/fade/slide with linear easing; 2–10 seconds. `shapeOpacity` and `imageFit` do not affect this subset (shape and imported image absent). Fonts, line wrapping and baseline metrics differ between browser canvas and the fixed DejaVu renderer, so semantic geometry is matched but pixel parity is **not** claimed. Preview the resulting actual renderer poster/movie before any approval. The rich Browser PNG and JSON exports still support imported assets, gradients, textures, shapes, other fonts and motion variants; they are separate formats and are not passed silently to the renderer.

`renderer-safe-example.json` is an asset-free input sample; `renderer-safe-composition.json` is its real validated output; four PNGs are actual renderer posters at each supported dimension (example only). Run `python prototype/test_adapter.py` for real renderer validation and rejection tests.

No external posting, accounts, credential processing or real customer asset use. Browser WebM capture, when supported, is distinct from deterministic renderer MP4/WebM exports. The restricted renderer is the production-format route and its actual poster/movie must be reviewed. The HTML5 replay is an independently playable offline presentation, not a video or publishing integration.

## Verification
HTML and JavaScript source checked. The sandbox contains a Chromium wrapper but the underlying Chromium executable is absent, so rendered browser QA did not run in this environment. A JavaScript logic smoke check is included; it does not substitute for browser verification. Actual browser acceptance source is `browser-smoke.cjs`:
```sh
SS_CREATIVE_PROTOTYPE_HTML="$PWD/prototype/index.html" SS_PLAYWRIGHT_MODULE=/path/to/playwright node prototype/browser-smoke.cjs
```
It uses file URLs only and rejects network attempts, tests real canvas changes, raster MIME/dimensions, local logo embedded in safely escaped HTML5 replay, manual playback, reduced-motion, custom canvas and mobile overflow. It reports actual encoder capability. Set `SS_TEST_WEBM_CAPTURE=1` to additionally exercise a real 2-second WebM download when the browser reports support (optional because some CI/virtual browsers cannot record reliably).
