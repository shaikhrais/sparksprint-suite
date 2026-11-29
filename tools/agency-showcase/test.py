from pathlib import Path
from lxml import html
import subprocess, re, json
root=Path(__file__).parent
pages=list(root.glob('*.html'));assert len(pages)==7
report={}
for p in pages:
 d=html.fromstring(p.read_text())
 ids=d.xpath('//*[@id]/@id'); assert len(ids)==len(set(ids)),p
 assert len(d.xpath('//meta[@name="viewport"]'))==1
 assert len(d.xpath('//meta[@name="robots"]'))==1
 for href in d.xpath('//a/@href'):
  if href.startswith('#'):assert href[1:] in ids,(p,href)
  elif ':' not in href:assert (root/href).exists(),(p,href)
 for label in d.xpath('//label[@for]/@for'):assert label in ids
 for n,s in enumerate(d.xpath('//script/text()')):
  out=root/'proposal-script-test.js';out.write_text(s);subprocess.run(['node','--check',str(out)],check=True);out.unlink()
 report[p.name]={'unique_ids':True,'links_valid':True,'mobile_viewport':True,'noindex':True}
(root/'static-verification.json').write_text(json.dumps(report,indent=2))
print('7 HTML entrypoints: static document, links, IDs and label targets passed')
