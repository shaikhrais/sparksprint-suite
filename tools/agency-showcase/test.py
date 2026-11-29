from pathlib import Path
from html.parser import HTMLParser
import subprocess,json,tempfile
root=Path(__file__).parent
pages=list(root.glob('*.html'));assert len(pages)==7
class Inspector(HTMLParser):
 def __init__(self):
  super().__init__();self.ids=[];self.links=[];self.labels=[];self.meta=[];self.scripts=[];self.in_script=False
 def handle_starttag(self,tag,attrs):
  a=dict(attrs)
  if 'id' in a:self.ids.append(a['id'])
  if tag=='a' and 'href' in a:self.links.append(a['href'])
  if tag=='label' and 'for' in a:self.labels.append(a['for'])
  if tag=='meta':self.meta.append(a.get('name'))
  if tag=='script':self.scripts.append('');self.in_script=True
 def handle_endtag(self,tag):
  if tag=='script':self.in_script=False
 def handle_data(self,data):
  if self.in_script:self.scripts[-1]+=data
report={}
for p in pages:
 d=Inspector();d.feed(p.read_text());assert len(d.ids)==len(set(d.ids)),p
 assert d.meta.count('viewport')==1
 assert d.meta.count('robots')==1
 for href in d.links:
  if href.startswith('#'):assert href[1:] in d.ids,(p,href)
  elif ':' not in href:assert (root/href).exists(),(p,href)
 for label in d.labels:assert label in d.ids
 for code in d.scripts:
  with tempfile.NamedTemporaryFile(mode='w',suffix='.js') as out:
   out.write(code);out.flush();subprocess.run(['node','--check',out.name],check=True)
 report[p.name]={'unique_ids':True,'links_valid':True,'mobile_viewport':True,'noindex':True}
(root/'static-verification.json').write_text(json.dumps(report,indent=2))
print('7 HTML entrypoints: static document, links, IDs and label targets passed')
