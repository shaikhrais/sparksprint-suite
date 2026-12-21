'use strict';
const assert=require('assert'),fs=require('fs');
const core=require('../assets/screenshot-pdf-core.js');
const jpg1=Uint8Array.from(Buffer.from('/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAAYEBQYFBAYGBQYHBwYIChAKCgkJChQODwwQFxQYGBcUFhYaHSUfGhsjHBYWICwgIyYnKSopGR8tMC0oMCUoKSj/2wBDAQcHBwoIChMKChMoGhYaKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCj/wAARCAAoAEADASIAAhEBAxEB/8QAHwAAAQUBAQEBAQEAAAAAAAAAAAECAwQFBgcICQoL/8QAtRAAAgEDAwIEAwUFBAQAAAF9AQIDAAQRBRIhMUEGE1FhByJxFDKBkaEII0KxwRVS0fAkM2JyggkKFhcYGRolJicoKSo0NTY3ODk6Q0RFRkdISUpTVFVWV1hZWmNkZWZnaGlqc3R1dnd4eXqDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8vP09fb3+Pn6/8QAHwEAAwEBAQEBAQEBAQAAAAAAAAECAwQFBgcICQoL/8QAtREAAgECBAQDBAcFBAQAAQJ3AAECAxEEBSExBhJBUQdhcRMiMoEIFEKRobHBCSMzUvAVYnLRChYkNOEl8RcYGRomJygpKjU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6goOEhYaHiImKkpOUlZaXmJmaoqOkpaanqKmqsrO0tba3uLm6wsPExcbHyMnK0tPU1dbX2Nna4uPk5ebn6Onq8vP09fb3+Pn6/9oADAMBAAIRAxEAPwD6I8c+LbDwbpMWoapFdSwyzi3C26qzbirNk7mAxhT3rhv+F8+GP+fDWv8AvzF/8co/aX/5ESw/7CUf/oqWvIPhp4D/AOE2/tL/AImX2H7H5f8Ayw83fv3f7Qxjb+tfT5dl2DqYP6zibqz8/ToS3Y9f/wCF8+GP+fDWv+/MX/xyj/hfPhj/AJ8Na/78xf8AxyuX/wCFD/8AUx/+SP8A9so/4UP/ANTH/wCSP/2ytPq+S/zv/wAm/wAieY6j/hfPhj/nw1r/AL8xf/HKP+F8+GP+fDWv+/MX/wAcrl/+FD/9TH/5I/8A2yj/AIUP/wBTH/5I/wD2yj6vkv8AO/8Ayb/IOY6j/hfPhj/nw1r/AL8xf/HK63wF480vxv8Abv7KgvYfsfl+Z9pRVzv3YxtY/wB0/pXgPxF+Gn/CG6JBqH9rfbfNuFg8v7N5eMqzZzvP93pjvXZ/suf8zN/26/8AtWpxuXYFYKWJw13a3ful1GpXN79pf/kRLD/sJR/+ipa5f9mn/mY/+3b/ANq11H7S/wDyIlh/2Eo//RUteXfCLxvpvg3+1v7UgvJftflbPs6K2Nm/OdzD+8K2wVKdbJ5Qpq7b/VCkfS9FeW/8Lv8ADf8Az5ax/wB+o/8A45R/wu/w3/z5ax/36j/+OV5X9l4v/n2ybHqVFeW/8Lv8N/8APlrH/fqP/wCOUf8AC7/Df/PlrH/fqP8A+OUf2Xi/+fbCwftFf8iTZf8AYRT/ANFy1m/suf8AMzf9uv8A7Vrnfit8RdJ8XeHbew023v4po7pZybhEVdoR1xwx5ywrov2XP+Zm/wC3X/2rXr1aNShk84VFZ3X/AKUionpfxL8Hf8JvoUGm/bvsPlXK3HmeT5ucK64xuH97rntXmn/DPv8A1M3/AJIf/bKKK+ew2aYrCw9nRnZei/VF2Qf8M+/9TN/5If8A2yj/AIZ9/wCpm/8AJD/7ZRRW/wDb2P8A+fn4R/yCyD/hn3/qZv8AyQ/+2Uf8M+/9TN/5If8A2yiij+3sf/z8/CP+QWQf8M+/9TN/5If/AGyu8+Fvw+/4QT+0/wDiZ/b/ALb5X/Lv5WzZv/2mznf7dKKKxr5ti8RTdKrO8X5L/ILI/9k=','base64'));
const jpg2=Uint8Array.from(Buffer.from('/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAAYEBQYFBAYGBQYHBwYIChAKCgkJChQODwwQFxQYGBcUFhYaHSUfGhsjHBYWICwgIyYnKSopGR8tMC0oMCUoKSj/2wBDAQcHBwoIChMKChMoGhYaKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCj/wAARCABAACgDASIAAhEBAxEB/8QAHwAAAQUBAQEBAQEAAAAAAAAAAAECAwQFBgcICQoL/8QAtRAAAgEDAwIEAwUFBAQAAAF9AQIDAAQRBRIhMUEGE1FhByJxFDKBkaEII0KxwRVS0fAkM2JyggkKFhcYGRolJicoKSo0NTY3ODk6Q0RFRkdISUpTVFVWV1hZWmNkZWZnaGlqc3R1dnd4eXqDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8vP09fb3+Pn6/8QAHwEAAwEBAQEBAQEBAQAAAAAAAAECAwQFBgcICQoL/8QAtREAAgECBAQDBAcFBAQAAQJ3AAECAxEEBSExBhJBUQdhcRMiMoEIFEKRobHBCSMzUvAVYnLRChYkNOEl8RcYGRomJygpKjU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6goOEhYaHiImKkpOUlZaXmJmaoqOkpaanqKmqsrO0tba3uLm6wsPExcbHyMnK0tPU1dbX2Nna4uPk5ebn6Onq8vP09fb3+Pn6/9oADAMBAAIRAxEAPwD6I8c+LbDwbpMWoapFdSwyzi3C26qzbirNk7mAxhT3rhv+F8+GP+fDWv8AvzF/8co/aX/5ESw/7CUf/oqWvIPhp4D/AOE2/tL/AImX2H7H5f8Ayw83fv3f7Qxjb+tfT5dl2DqYP6zibqz8/ToS3Y9f/wCF8+GP+fDWv+/MX/xyj/hfPhj/AJ8Na/78xf8AxyuX/wCFD/8AUx/+SP8A9srlviL8NP8AhDdEg1D+1vtvm3CweX9m8vGVZs53n+70x3ropYLJ601ThJtv1/yJ5j37wF480vxv9u/sqC9h+x+X5n2lFXO/djG1j/dP6UV5p+y5/wAzN/26/wDtWivAzTDQwuKnRp7K35JlrY3v2l/+REsP+wlH/wCipa5f9mn/AJmP/t2/9q11H7S//IiWH/YSj/8ARUtcv+zT/wAzH/27f+1a9vD/APIln6/+3IiR7dXlv7RX/Ik2X/YRT/0XLXqVeW/tFf8AIk2X/YRT/wBFy152V/73T9SUZv7Ln/Mzf9uv/tWij9lz/mZv+3X/ANq0VGff7/U+X/pKNVsb37S//IiWH/YSj/8ARUtcv+zT/wAzH/27f+1a6j9pf/kRLD/sJR/+ipa5f9mn/mY/+3b/ANq16mH/AORLP1/9uREj26vLf2iv+RJsv+win/ouWvUq8t/aK/5Emy/7CKf+i5a87K/97p+pKM39lz/mZv8At1/9q0Ufsuf8zN/26/8AtWioz7/f6ny/9JRqtje/aX/5ESw/7CUf/oqWvLvhF4303wb/AGt/akF5L9r8rZ9nRWxs35zuYf3hXv3xL8Hf8JvoUGm/bvsPlXK3HmeT5ucK64xuH97rntXmn/DPv/Uzf+SH/wBsr0suxuCWB+rYmVrvs+9+iJkrml/wu/w3/wA+Wsf9+o//AI5XF/Fb4i6T4u8O29hptvfxTR3Szk3CIq7QjrjhjzlhXRf8M+/9TN/5If8A2yj/AIZ9/wCpm/8AJD/7ZXRRq5PQqKpCbuvKX+QuUP2XP+Zm/wC3X/2rRXefC34ff8IJ/af/ABM/t/23yv8Al38rZs3/AO02c7/bpRXz+bV6eIxc6tJ3i7fki1sf/9k=','base64'));
assert(core.validJPEG(jpg1)&&core.validJPEG(jpg2),'Synthetic JPEGs valid');
assert.deepStrictEqual(core.scaledDimensions(4800,2400),{width:2400,height:1200});
assert.deepStrictEqual(core.scaledDimensions(500,250),{width:500,height:250});
assert.deepStrictEqual(core.fit(1000,2000,200,300),{width:150,height:300});
const images=[
 {jpeg:jpg1,width:64,height:40,title:'Synthetic (desktop) \ test',url:'https://example.invalid/public/',source:'Human-selected screen capture',addedUTC:'2026-11-30T02:00:00Z',caption:'(Caption)'},
 {jpeg:jpg2,width:40,height:64,title:'Synthetic mobile',url:'https://example.invalid/other/',source:'Human-imported local image',addedUTC:'2026-11-30T02:00:01Z'}
];
const bytes=core.buildPdf(images),pdf=Buffer.from(bytes),latin=pdf.toString('latin1');
assert(latin.startsWith('%PDF-1.4')&&latin.endsWith('%%EOF\n'),'PDF framing');
assert(latin.includes('/Count 2')&&latin.includes('/MediaBox [0 0 842 595]')&&latin.includes('/MediaBox [0 0 595 842]'),'Actual two-page mixed orientation');
assert(latin.includes('/Filter /DCTDecode')&&latin.includes('Human-selected, not verified'),'JPEG objects and honest evidence label');
assert(latin.includes('Synthetic \\(desktop\\)')&&latin.includes('Caption: \\(Caption\\)'),'Escaped PDF text literals');
const xrefOffset=Number(latin.match(/startxref\n(\d+)\n%%EOF/)[1]);
assert.strictEqual(pdf.subarray(xrefOffset,xrefOffset+4).toString(),'xref','Xref pointer uses bytes');
const xref=latin.slice(xrefOffset).split('\n');
const count=Number(xref[1].split(' ')[1]);
assert.strictEqual(count,10,'Catalog/pages/font and 3 objects per image');
for(let n=1;n<count;n++){
 const match=xref[n+2].match(/^(\d{10}) 00000 n /);assert(match,'xref row '+n);
 const offset=Number(match[1]);assert.strictEqual(pdf.subarray(offset,offset+String(n+' 0 obj').length).toString(),n+' 0 obj','Exact byte offset '+n);
}
assert(pdf.includes(Buffer.from(jpg1))&&pdf.includes(Buffer.from(jpg2)),'Actual raw JPEG bytes embedded');
assert.throws(()=>core.buildPdf([]),/Select between/);
assert.throws(()=>core.buildPdf([{...images[0],jpeg:new Uint8Array([1,2]),width:64,height:40}]),/Invalid JPEG/);
assert.throws(()=>core.buildPdf([{...images[0],width:2401}]),/Invalid JPEG/);
assert.throws(()=>core.buildPdf(Array(101).fill(images[0])),/Select between/);
if(process.argv[2])fs.writeFileSync(process.argv[2],pdf);
console.log('Screenshot PDF two-page JPEG stream, orientation, xref and input limits verified.');
