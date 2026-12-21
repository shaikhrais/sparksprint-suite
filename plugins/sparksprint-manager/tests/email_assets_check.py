import importlib.util
from pathlib import Path
import unittest
base=Path(__file__).resolve().parents[1]
spec=importlib.util.spec_from_file_location("manager_builder",base/"tools"/"build_bundle.py")
module=importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)
class AssetTests(unittest.TestCase):
    def test_all_declared_assets_parse(self):
        root=base.parent/"sparksprint-email-automation"
        self.assertEqual(len(module.EMAIL_ASSET_PATHS),13)
        for rel in module.EMAIL_ASSET_PATHS:
            module.validate_email_asset("sparksprint-email-automation",rel,(root/rel).read_bytes())
    def test_exact_png_material(self):
        root=base.parent/"sparksprint-email-automation"
        self.assertEqual(len(module.EMAIL_IMAGE_HASHES),4)
        for rel in module.EMAIL_IMAGE_HASHES:
            payload=(root/rel).read_bytes()
            module.validate_email_image("sparksprint-email-automation",rel,payload)
            for bad_slug,bad_rel,bad_payload in [("sparksprint-mail",rel,payload),("sparksprint-email-automation","assets/unknown.png",payload),("sparksprint-email-automation",rel,payload+b"X")]:
                with self.assertRaises(RuntimeError):module.validate_email_image(bad_slug,bad_rel,bad_payload)
    def test_unapproved_name_and_module_rejected(self):
        for slug,rel in [("sparksprint-email-automation","assets/unknown.json"),("sparksprint-mail",module.EMAIL_CATALOG_PATH),("sparksprint-email-automation","assets/email-templates/../audit-welcome.json")]:
            with self.assertRaises(RuntimeError):module.validate_email_asset(slug,rel,b"{}")
    def test_invalid_content_rejected(self):
        for data in [b"{}",b"<script>",b'{"schema_version":1,"status":"draft","blueprints":[],"status":"duplicate"}',b'{"schema_version":NaN,"status":"draft","blueprints":[]}',b" "*65537,b"\xff"]:
            with self.assertRaises(RuntimeError):module.validate_email_asset("sparksprint-email-automation",module.EMAIL_CATALOG_PATH,data)
if __name__=="__main__":unittest.main(verbosity=2)
