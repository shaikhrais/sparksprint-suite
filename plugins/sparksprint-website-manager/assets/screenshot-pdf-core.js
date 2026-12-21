/* Original local JPEG-backed PDF writer. No external library, network or persistence. */
(function (factory) {
    'use strict';
    const api = factory();
    if (typeof module === 'object' && module.exports) module.exports = api;
    else if (typeof window !== 'undefined') window.SparkSprintScreenshotPDF = api;
})(function () {
    'use strict';
    const MAX_IMAGES = 100;
    const MAX_BYTES = 64 * 1024 * 1024;
    const MAX_DIMENSION = 2400;
    const encoder = new TextEncoder();
    const ascii = value => String(value ?? '').normalize('NFKD').replace(/[\u0300-\u036f]/g, '').replace(/[^\x20-\x7e]/g, '?');
    const literal = value => '(' + ascii(value).replace(/([\\()])/g, '\\$1') + ')';
    const shorten = (value, length) => {
        const clean = ascii(value);
        return clean.length > length ? clean.slice(0, Math.max(0,length-3)) + '...' : clean;
    };
    function fit(width, height, availableWidth, availableHeight) {
        if (![width,height,availableWidth,availableHeight].every(x => Number.isFinite(x) && x > 0)) throw Error('Invalid image dimensions.');
        const scale = Math.min(availableWidth / width, availableHeight / height);
        return { width: width * scale, height: height * scale };
    }
    function scaledDimensions(width,height) {
        const size = fit(width,height,MAX_DIMENSION,MAX_DIMENSION);
        const factor = Math.min(1,size.width/width);
        return {width: Math.max(1,Math.round(width*factor)),height: Math.max(1,Math.round(height*factor))};
    }
    function validJPEG(bytes) {
        return bytes instanceof Uint8Array && bytes.length > 8 && bytes[0] === 0xff && bytes[1] === 0xd8 && bytes[bytes.length-2] === 0xff && bytes[bytes.length-1] === 0xd9;
    }
    function concat(parts) {
        const length = parts.reduce((sum,item)=>sum+item.length,0);
        const output = new Uint8Array(length);
        let offset=0;for(const part of parts){output.set(part,offset);offset+=part.length;}
        return output;
    }
    function buildPdf(images){
        if (!Array.isArray(images) || !images.length || images.length > MAX_IMAGES) throw Error('Select between 1 and '+MAX_IMAGES+' captured images.');
        let compressed = 0;
        for (const image of images) {
            if(!image || !validJPEG(image.jpeg) || !Number.isInteger(image.width)||!Number.isInteger(image.height)||image.width<1||image.width>MAX_DIMENSION||image.height<1||image.height>MAX_DIMENSION)throw Error('Invalid JPEG screenshot.');
            compressed += image.jpeg.length;
            if (compressed > MAX_BYTES) throw Error('Compressed screenshot data exceeds the 64 MB session limit.');
        }
        const text = value => encoder.encode(value);
        const objects = [null,null,null,null];
        const reserve = () => {objects.push(null);return objects.length-1;};
        const put = (id,parts) => {objects[id]=Array.isArray(parts)?parts:[text(parts)];};
        const pages = [];
        put(1,'<< /Type /Catalog /Pages 2 0 R >>');
        put(3,'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>');
        const fixed = number => Number(number.toFixed(2)).toString();
        images.forEach((image,index) => {
            const picture = reserve(), content = reserve(), page = reserve();
            const landscape=image.width>image.height*1.1;
            const w=landscape?842:595,h=landscape?595:842,margin=30,header=108,bottom=28;
            const areaW=w-2*margin,areaH=h-header-bottom;
            const shown=fit(image.width,image.height,areaW,areaH);
            const x=margin+(areaW-shown.width)/2,y=bottom+(areaH-shown.height)/2;
            const lines=[
                'BT /F1 15 Tf '+margin+' '+(h-28)+' Td '+literal(shorten(image.title,landscape?55:37))+' Tj ET',
                'BT /F1 9 Tf '+margin+' '+(h-44)+' Td '+literal(shorten(image.url,landscape?90:62))+' Tj ET',
                'BT /F1 9 Tf '+margin+' '+(h-58)+' Td '+literal(shorten('Added UTC: '+(image.addedUTC||'Unknown'),landscape?90:62))+' Tj ET',
                'BT /F1 9 Tf '+margin+' '+(h-72)+' Td '+literal(shorten(image.source||'Human-selected image',landscape?90:62))+' Tj ET',
                'BT /F1 9 Tf '+margin+' '+(h-86)+' Td '+literal(shorten(image.caption?'Caption: '+image.caption:'Route shown in image not independently verified.',landscape?90:62))+' Tj ET',
                'q '+fixed(shown.width)+' 0 0 '+fixed(shown.height)+' '+fixed(x)+' '+fixed(y)+' cm /Im0 Do Q',
                'BT /F1 9 Tf '+margin+' 13 Td '+literal('SparkSprint screenshot report | Page '+(index+1)+' of '+images.length+' | Human-selected, not verified')+' Tj ET'
            ].join('\n');
            const stream=text(lines);
            put(picture,[text('<< /Type /XObject /Subtype /Image /Width '+image.width+' /Height '+image.height+' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length '+image.jpeg.length+' >>\nstream\n'),image.jpeg,text('\nendstream')]);
            put(content,[text('<< /Length '+stream.length+' >>\nstream\n'),stream,text('\nendstream')]);
            put(page,'<< /Type /Page /Parent 2 0 R /MediaBox [0 0 '+w+' '+h+'] /Resources << /Font << /F1 3 0 R >> /XObject << /Im0 '+picture+' 0 R >> >> /Contents '+content+' 0 R >>');
            pages.push(page);
        });
        put(2,'<< /Type /Pages /Count '+pages.length+' /Kids ['+pages.map(id=>id+' 0 R').join(' ')+'] >>');
        const parts=[text('%PDF-1.4\n'),new Uint8Array([0x25,0xe2,0xe3,0xcf,0xd3,0x0a])];
        let offset=parts.reduce((sum,item)=>sum+item.length,0);
        const offsets=[0];
        for(let id=1;id<objects.length;id++){
            offsets[id]=offset;
            const head=text(id+' 0 obj\n'),tail=text('\nendobj\n'),body=objects[id];
            const next=[head,...body,tail];parts.push(...next);offset+=next.reduce((sum,item)=>sum+item.length,0);
        }
        const startXref=offset;
        const xref='xref\n0 '+objects.length+'\n0000000000 65535 f \n'+offsets.slice(1).map(pos=>String(pos).padStart(10,'0')+' 00000 n \n').join('')+
            'trailer\n<< /Size '+objects.length+' /Root 1 0 R >>\nstartxref\n'+startXref+'\n%%EOF\n';
        parts.push(text(xref));
        return concat(parts);
    }
    return Object.freeze({buildPdf,fit,scaledDimensions,validJPEG,MAX_IMAGES,MAX_BYTES,MAX_DIMENSION});
});
