"""Synthetic local fixtures: validation, deterministic raster/MP4, no external services."""
import copy
import hashlib
import json
from pathlib import Path
import tempfile
import unittest
from renderer import CompositionError, Renderer, ROOT, available_formats, export, load, requested_formats, transform_at, validate

def tiny():
    return {
        "version":1,"canvas":{"width":128,"height":128,"fps":6,"frames":6},"poster_frame":5,
        "layers":[
            {"id":"bg","type":"gradient","top":"#18243E","bottom":"#3425A1"},
            {"id":"shape","type":"rect","width":32,"height":32,"fill":"#06D9FA","radius":4,
             "transform":{"x":0,"y":0,"opacity":1,"scale":1},
             "keyframes":[{"frame":0,"easing":"linear","x":0,"y":20,"opacity":1,"scale":1},
                           {"frame":5,"easing":"linear","x":80,"y":20,"opacity":1,"scale":1}]},
            {"id":"title","type":"text","text":"Demo","width":100,"height":35,"font":"bold","size":20,"fill":"#FFFFFF","spacing":0,"align":"left",
             "transform":{"x":12,"y":90,"opacity":1,"scale":1},"keyframes":[]}
        ]
    }

class Fixtures(unittest.TestCase):
    def test_example(self):
        doc=load(ROOT/"example-composition.json")
        r=Renderer(doc)
        self.assertEqual(len(r.comp["layers"]),25)
        self.assertEqual(r.frame(doc["poster_frame"]).size,(1080,1080))
        self.assertNotEqual(r.frame(0).tobytes(),r.frame(191).tobytes())

    def test_exact_interpolation(self):
        loc=tiny()["layers"][1]
        self.assertEqual(transform_at(loc,2),(32,20,1,1))
        self.assertEqual(transform_at(loc,5),(80,20,1,1))

    def test_pixel_motion_and_determinism(self):
        r=Renderer(tiny())
        a,b=r.frame(0),r.frame(5)
        self.assertEqual(a.getpixel((15,35)),(6,217,250))
        self.assertEqual(b.getpixel((90,35)),(6,217,250))
        self.assertNotEqual(a.tobytes(),b.tobytes())
        self.assertEqual(b.tobytes(),Renderer(tiny()).frame(5).tobytes())

    def test_reject_unknown_fields(self):
        comp=tiny();comp["layers"][1]["script"]="ignored?"
        with self.assertRaises(CompositionError):validate(comp)

    def test_reject_invalid_color(self):
        comp=tiny();comp["layers"][1]["fill"]="url(remote)"
        with self.assertRaises(CompositionError):validate(comp)

    def test_reject_untrusted_asset_reference(self):
        for target in ("https://example.invalid/logo.png","../../file","private-client-logo"):
            comp=tiny();comp["layers"][1]={"id":"logo","type":"logo","width":32,"height":32,"asset":target,
                   "transform":{"x":0,"y":0,"opacity":1,"scale":1},"keyframes":[]}
            with self.assertRaises(CompositionError):validate(comp)

    def test_reject_limits(self):
        for field,value in [("width",4096),("height",127),("fps",120),("frames",301)]:
            comp=tiny();comp["canvas"][field]=value
            with self.assertRaises(CompositionError):validate(comp)

    def test_reject_invalid_types(self):
        for value in (True,None,[],float("inf"),10**2000):
            comp=tiny();comp["layers"][1]["transform"]["x"]=value
            with self.assertRaises(CompositionError):validate(comp)

    def test_reject_keyframe_order_and_bounds(self):
        for val in (0,6,-1):
            comp=tiny();comp["layers"][1]["keyframes"][1]["frame"]=val
            with self.assertRaises(CompositionError):validate(comp)

    def test_reject_text_clipping(self):
        comp=tiny();comp["layers"][2]["width"]=5
        with self.assertRaises(CompositionError):Renderer(comp)

    def test_reject_surrogates(self):
        comp=tiny();comp["layers"][2]["text"]="\ud800"
        with self.assertRaises(CompositionError):validate(comp)

    def test_reject_unbounded_json_and_duplicate_keys(self):
        with tempfile.TemporaryDirectory() as tmp:
            p=Path(tmp)/"input.json"
            for content in (b'{"version":1,"version":1}',b' '*131073,b'{"x":NaN}',b'{"x":99999999999999999999999}'):
                p.write_bytes(content)
                with self.assertRaises(CompositionError):load(p)

    def test_exact_encoded_motion(self):
        with tempfile.TemporaryDirectory() as tmp:
            p=Path(tmp);a=export(tiny(),p/"a");b=export(tiny(),p/"b")
            self.assertEqual(a["poster_sha256"],b["poster_sha256"])
            self.assertEqual(a["animation_sha256"],b["animation_sha256"])
            self.assertEqual(a["video"]["frames"],6)
            self.assertEqual(a["video"]["duration_seconds"],1.0)
            self.assertEqual(a["video"]["audio_tracks"],0)
            self.assertGreater(len(set(a["rendered_sample_rgb_sha256"].values())),1)
            self.assertEqual(hashlib.sha256((p/"a"/"animation.mp4").read_bytes()).hexdigest(),a["animation_sha256"])

    def test_selected_static_formats(self):
        with tempfile.TemporaryDirectory() as tmp:
            out=Path(tmp)
            m=export(tiny(),out,("png","jpeg","webp"))
            self.assertEqual(set(m["exports"]),{"png","jpeg","webp"})
            self.assertTrue(m["exports"]["png"]["pixel_exact"])
            self.assertTrue(m["exports"]["webp"]["pixel_exact"])
            self.assertFalse(m["exports"]["jpeg"]["pixel_exact"])
            self.assertLess(m["exports"]["jpeg"]["mean_abs_channel_difference"],10)
            self.assertEqual(set(p.name for p in out.iterdir()),{"poster.png","poster.jpg","poster.webp","manifest.json"})
            self.assertEqual(m["canvas"],tiny()["canvas"])

    def test_optional_motion_formats(self):
        support=available_formats()
        available=tuple(k for k in ("webm","gif") if support[k])
        if not available: self.skipTest("Optional local codecs unavailable")
        with tempfile.TemporaryDirectory() as tmp:
            m=export(tiny(),Path(tmp),available)
            if "webm" in available:
                v=m["exports"]["webm"]
                self.assertEqual((v["codec"],v["frames"],v["duration_seconds"]),("vp9",6,1.0))
            if "gif" in available:
                g=m["exports"]["gif"]
                self.assertEqual((g["width"],g["height"]),(128,128))
                self.assertGreater(g["distinct_decoded_frames"],1)
                self.assertAlmostEqual(g["duration_seconds"],1.0,delta=.1)

    def test_export_selection_rejects_unknown_duplicate(self):
        for formats in ((),("mp4","svg"),"../png",("jpeg","jpeg")):
            with self.assertRaises(CompositionError):requested_formats(formats)

    def test_gif_budget_does_not_resize(self):
        comp=load(ROOT/"example-composition.json")
        with tempfile.TemporaryDirectory() as tmp:
            with self.assertRaisesRegex(CompositionError,"GIF exceeds optional render budget"):
                export(comp,Path(tmp),("gif",))

if __name__=="__main__":unittest.main(verbosity=2)
