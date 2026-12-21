import tempfile
from pathlib import Path
import unittest
from motion_export import convert, run, sha


class MotionExportTests(unittest.TestCase):
    def test_synthetic_exact_approval(self):
        with tempfile.TemporaryDirectory() as t:
            temp = Path(t)
            source = temp / "approved.webm"
            # Deterministic generated fixture, no customer data or externally obtained file.
            run("ffmpeg", ["-v", "error", "-nostdin", "-f", "lavfi", "-i", "testsrc2=size=320x240:rate=15",
                           "-t", "2", "-c:v", "libvpx-vp9", "-threads", "2", "-pix_fmt", "yuv420p", str(source)])
            approved = sha(source)
            result = convert(source, temp / "verified", approved, 320, 240, 2)
            self.assertEqual(result["status"], "offline_verified_exports")
            self.assertFalse(result["publication_authorized"])
            self.assertEqual(len(result["exports"]), 2)
            for entry in result["exports"]:
                self.assertEqual(sha(temp / "verified" / entry["file"]), entry["sha256"])
                self.assertEqual((entry["width"], entry["height"]), (320, 240))
            self.assertTrue((temp / "verified" / "manifest.json").is_file())
            for bad_hash, w, h, sec in [("0"*64,320,240,2), (approved,322,240,2), (approved,320,240,3),
                                         (approved,321,240,2), (approved,320,240,16)]:
                with self.assertRaises(ValueError):
                    convert(source, temp / "rejected", bad_hash, w, h, sec)
                self.assertFalse((temp / "rejected").exists())
            with self.assertRaises(FileExistsError):
                convert(source, temp / "verified", approved, 320, 240, 2)


if __name__ == "__main__":
    unittest.main()
