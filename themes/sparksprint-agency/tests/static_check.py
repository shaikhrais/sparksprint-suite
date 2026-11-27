import json
import re
import unittest
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
class ThemeChecks(unittest.TestCase):
    def test_theme_json(self):
        data=json.loads((ROOT/'theme.json').read_text())
        self.assertEqual(data["version"],3)
        palette={x["slug"]:x["color"] for x in data["settings"]["color"]["palette"]}
        self.assertEqual(palette["ink"],"#132536")
        self.assertEqual(palette["accent"],"#007e79")
        self.assertEqual(palette["surface"],"#f1f8f7")
        sizes={x["slug"] for x in data["settings"]["typography"]["fontSizes"]}
        self.assertTrue({"hero","heading","large","small"} <= sizes)
    def test_block_comments(self):
        for file in [*ROOT.glob("parts/*.html"),*ROOT.glob("templates/*.html"),*ROOT.glob("patterns/*.php")]:
            stack=[]
            for comment in re.finditer(r"<!--\s*(/?)wp:([a-z0-9/-]+)(.*?)-->",file.read_text(),re.S):
                close, name, body=comment.groups()
                body=body.strip()
                if close:
                    self.assertTrue(stack,file.name)
                    self.assertEqual(stack.pop(),name,file.name)
                else:
                    standalone=body.endswith("/")
                    if standalone: body=body[:-1].strip()
                    if body: json.loads(body)
                    if not standalone: stack.append(name)
            self.assertFalse(stack,file.name)
    def test_template_content_and_native_navigation(self):
        for name in ["front-page","page","single"]:
            source=(ROOT/f"templates/{name}.html").read_text()
            self.assertEqual(source.count("<!-- wp:post-content"),1)
            self.assertIn('<main class="wp-block-group',source)
            self.assertIn('{"slug":"header","tagName":"header"}',source)
            self.assertIn('{"slug":"footer","tagName":"footer"}',source)
        header=(ROOT/"parts/header.html").read_text()
        self.assertIn("wp:site-logo",header)
        self.assertIn("wp:site-title",header)
        self.assertIn('"overlayMenu":"mobile"',header)
        self.assertNotIn('"ref":',header)
    def test_no_destructive_theme_operations(self):
        source=(ROOT/"functions.php").read_text()
        self.assertNotRegex(source,r"\b(wp_insert_post|wp_update_post|wp_delete_post|wp_remote_get|wp_remote_post|wp_mail|activate_plugin|update_option)\s*\(")
        self.assertIn("add_theme_support('woocommerce')",source)
        self.assertIn("post_status === 'publish'",source)
        self.assertIn("post_password === ''",source)
    def test_pattern_is_opt_in_and_cta(self):
        p=(ROOT/"patterns/agency-home.php").read_text()
        for t in ("ss-home-hero","ss-service-card","ss-industry-card","ss-audit-cta","sparksprint_agency_audit_cta"):
            self.assertIn(t,p)
        self.assertEqual(p.count('<h1 '),1)
        self.assertNotRegex(p,r"(?i)\b(guaranteed leads|client testimonial|\$[0-9])")
        self.assertNotIn("agency-home", (ROOT/"templates/front-page.html").read_text())
    def test_contrast(self):
        def luminance(s):
            vals=[int(s[i:i+2],16)/255 for i in (1,3,5)]
            return sum(c*x for c,x in zip([.2126,.7152,.0722],[v/12.92 if v<=.04045 else ((v+.055)/1.055)**2.4 for v in vals]))
        def contrast(a,b):
            x,y=sorted((luminance(a),luminance(b)))
            return (y+.05)/(x+.05)
        for colors in [("#132536","#ffffff"),("#456175","#ffffff"),("#00635f","#ffffff"),("#132536","#efb64a"),("#e4eeef","#132536"),("#456175","#f1f8f7")]:
            self.assertGreaterEqual(contrast(*colors),4.5,colors)
if __name__=="__main__": unittest.main(verbosity=2)
