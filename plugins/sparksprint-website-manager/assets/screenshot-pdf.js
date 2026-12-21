(function () {
    'use strict';
    const root=document.getElementById('ss-shot-workspace');
    const core=window.SparkSprintScreenshotPDF;
    if(!root||!core)return;
    const rows=Array.from(root.querySelectorAll('[data-ss-shot-route]'));
    const ack=root.querySelector('#ss-shot-ack'),status=root.querySelector('#ss-shot-status');
    const support=root.querySelector('#ss-shot-support'),progress=root.querySelector('#ss-shot-progress');
    const download=root.querySelector('#ss-shot-download'),selectPublic=root.querySelector('#ss-shot-select-public');
    const clear=root.querySelector('#ss-shot-clear');
    const images=new Map();
    let busy=false;
    const max=Math.min(core.MAX_IMAGES,Number(root.dataset.maxImages)||core.MAX_IMAGES);
    const canCapture=window.isSecureContext===true && typeof navigator.mediaDevices?.getDisplayMedia==='function';
    const canImport=typeof HTMLCanvasElement.prototype.toBlob==='function';
    support.textContent=canCapture
        ?'Browser screen capture is available. Permission is requested separately for each capture; it is not pre-authorized.'
        :'Browser screen capture is unavailable in this context or browser. Use a local JPEG, PNG or WebP screenshot import instead.';
    const key=row=>row.dataset.ssShotRoute;
    const selected=()=>rows.filter(row=>row.querySelector('.ss-shot-selected').checked);
    function totalBytes(except='') {
        let size=0;for(const [id,image] of images)if(id!==except)size+=image.jpeg.length;return size;
    }
    function update(message='') {
        const chosen=selected();
        const captured=chosen.filter(row=>images.has(key(row))).length;
        progress.max=Math.max(1,chosen.length);progress.value=captured;
        download.disabled=busy||!ack.checked||captured===0;
        download.textContent=captured&&captured<chosen.length?'Download captured PDF (partial '+captured+'/'+chosen.length+')':'Download captured PDF ('+captured+')';
        selectPublic.disabled=busy;clear.disabled=busy||images.size===0;ack.disabled=busy;
        status.textContent=(message?message+' · ':'')+captured+' / '+chosen.length+' selected routes captured · '+(totalBytes()/1048576).toFixed(1)+' MB local image data.';
        rows.forEach(row=>{
            const checked=row.querySelector('.ss-shot-selected').checked;
            row.querySelector('.ss-shot-selected').disabled=busy;
            row.querySelector('.ss-shot-capture').disabled=busy||!ack.checked||!checked||!canCapture;
            row.querySelector('.ss-shot-file').disabled=busy||!ack.checked||!checked||!canImport;
            row.querySelector('.ss-shot-remove').disabled=busy||!images.has(key(row));
        });
    }
    function remove(row) {
        const id=key(row),image=images.get(id);
        if(image)URL.revokeObjectURL(image.preview);
        images.delete(id);
        const preview=row.querySelector('.ss-shot-preview');preview.removeAttribute('src');preview.hidden=true;
        row.querySelector('.ss-shot-row-status').textContent='Not captured';
    }
    function validateSelection(row) {
        if(!ack.checked||!row.querySelector('.ss-shot-selected').checked)throw Error('Select the route and confirm privacy first.');
    }
    function drawCanvas(source,width,height) {
        if(!Number.isFinite(width)||!Number.isFinite(height)||width<1||height<1||width>16000||height>16000||width*height>50000000)throw Error('Screenshot dimensions exceed the safe local limit.');
        const size=core.scaledDimensions(width,height);
        const canvas=document.createElement('canvas');canvas.width=size.width;canvas.height=size.height;
        const ctx=canvas.getContext('2d',{alpha:false});
        if(!ctx)throw Error('Browser cannot create a local screenshot canvas.');
        ctx.fillStyle='#fff';ctx.fillRect(0,0,size.width,size.height);ctx.drawImage(source,0,0,size.width,size.height);
        return canvas;
    }
    function canvasJPEG(canvas) {
        return new Promise((resolve,reject)=>canvas.toBlob(blob=>{
            if(!blob||blob.type!=='image/jpeg'){reject(Error('Browser could not encode a JPEG image.'));return;}
            resolve(blob);
        },'image/jpeg',0.86));
    }
    function timeout(promise,milliseconds,message) {
        let timer;
        const limit=new Promise((_,reject)=>{timer=setTimeout(()=>reject(Error(message)),milliseconds);});
        return Promise.race([promise,limit]).finally(()=>clearTimeout(timer));
    }
    function waitForVideo(video) {
        return timeout(new Promise((resolve,reject)=>{
            if(video.readyState>=2&&video.videoWidth>0){resolve();return;}
            video.addEventListener('loadeddata',()=>resolve(),{once:true});
            video.addEventListener('error',()=>reject(Error('Selected screen could not provide a visible frame.')),{once:true});
        }),8000,'Selected screen did not provide a frame in time.');
    }
    async function capture() {
        if(!canCapture)throw Error('Screen capture is not supported here.');
        // Browser prompt is invoked only by the explicit route capture button.
        const video=document.createElement('video');
        const stream=await navigator.mediaDevices.getDisplayMedia({video:true,audio:false});
        video.muted=true;video.playsInline=true;
        let canvas;
        try {
            video.srcObject=stream;
            await timeout(video.play(),8000,'Selected screen did not start in time.');
            await waitForVideo(video);
            canvas=drawCanvas(video,video.videoWidth,video.videoHeight);
        } finally {
            // Stop every granted media track immediately after the visible frame is drawn.
            stream.getTracks().forEach(track=>track.stop());
            video.pause();video.srcObject=null;
        }
        const blob=await canvasJPEG(canvas);
        return {blob,width:canvas.width,height:canvas.height,source:'Human-selected screen capture (visible frame)'};
    }
    async function importImage(file) {
        if(!file||!['image/jpeg','image/png','image/webp'].includes(file.type)||file.size<1||file.size>20*1024*1024)throw Error('Choose a JPEG, PNG or WebP file of up to 20 MB.');
        let source,url='';
        try {
            if(typeof createImageBitmap==='function') source=await createImageBitmap(file);
            else {
                url=URL.createObjectURL(file);
                source=await new Promise((resolve,reject)=>{
                    const img=new Image();img.onload=()=>resolve(img);img.onerror=()=>reject(Error('Image could not be decoded.'));img.src=url;
                });
            }
            const canvas=drawCanvas(source,source.width||source.naturalWidth,source.height||source.naturalHeight);
            return {blob:await canvasJPEG(canvas),width:canvas.width,height:canvas.height,source:'Human-imported local image (original capture time unverified)'};
        } finally {
            if(source&&typeof source.close==='function')source.close();
            if(url)URL.revokeObjectURL(url);
        }
    }
    async function store(row,result) {
        const jpeg=new Uint8Array(await result.blob.arrayBuffer());
        if(!core.validJPEG(jpeg))throw Error('Browser output is not a valid JPEG stream.');
        const id=key(row);
        if(totalBytes(id)+jpeg.length>core.MAX_BYTES)throw Error('64 MB local image limit reached. Remove captures or download a smaller PDF.');
        remove(row);
        const preview=URL.createObjectURL(result.blob);
        images.set(id,{jpeg,width:result.width,height:result.height,preview,source:result.source,addedUTC:new Date().toISOString()});
        const img=row.querySelector('.ss-shot-preview');img.src=preview;img.hidden=false;
        row.querySelector('.ss-shot-row-status').textContent='Captured locally · '+result.width+' × '+result.height+' px · review the image before downloading.';
    }
    async function run(row,operation) {
        if(busy)return;
        let message='';
        try {
            validateSelection(row);busy=true;update('Waiting for local screenshot');
            const result=await operation();
            await store(row,result);
            message='Local image added';
        } catch(error) {
            message=error?.name==='NotAllowedError'?'Capture cancelled or permission not granted.':String(error?.message||'Image capture failed.');
            status.textContent=message;
            row.querySelector('.ss-shot-row-status').textContent=images.has(key(row))?'Existing local image retained; '+message:message;
        } finally {
            busy=false;update(message);
        }
    }
    rows.forEach(row=>{
        const checkbox=row.querySelector('.ss-shot-selected');
        checkbox.addEventListener('change',()=>{
            if(checkbox.checked&&selected().length>max){checkbox.checked=false;update('Selection cap reached; choose a smaller batch');return;}
            if(!checkbox.checked)remove(row);
            update();
        });
        row.querySelector('.ss-shot-capture').addEventListener('click',()=>run(row,capture));
        const file=row.querySelector('.ss-shot-file');
        file.addEventListener('change',()=>{const chosen=file.files?.[0];file.value='';if(chosen)run(row,()=>importImage(chosen));});
        row.querySelector('.ss-shot-remove').addEventListener('click',()=>{remove(row);update('Local image removed');});
    });
    ack.addEventListener('change',()=>update());
    selectPublic.addEventListener('click',()=>{
        let count=selected().length;
        for(const row of rows)if(row.dataset.kind==='public'&&!row.querySelector('.ss-shot-selected').checked&&count<max){row.querySelector('.ss-shot-selected').checked=true;count++;}
        update(count>=max?'Selection limit reached; private views are not automatically selected':'Public pages selected');
    });
    clear.addEventListener('click',()=>{rows.forEach(remove);update('All local images removed');});
    download.addEventListener('click',()=>{
        if(busy||!ack.checked)return;
        const captured=selected().filter(row=>images.has(key(row))).map(row=>{
            const item=images.get(key(row));
            return {jpeg:item.jpeg,width:item.width,height:item.height,source:item.source,addedUTC:item.addedUTC,
                title:row.querySelector('.ss-shot-title').textContent.trim(),url:row.querySelector('.ss-shot-url').textContent.trim(),
                caption:row.querySelector('.ss-shot-caption input').value};
        });
        try {
            const bytes=core.buildPdf(captured);
            const blob=new Blob([bytes],{type:'application/pdf'});
            const url=URL.createObjectURL(blob),link=document.createElement('a');
            link.href=url;link.download='sparksprint-screenshots-'+new Date().toISOString().slice(0,10)+'.pdf';
            document.body.append(link);link.click();link.remove();
            setTimeout(()=>URL.revokeObjectURL(url),30000);
            update('PDF created locally; your browser is downloading it');
        } catch(error) {update(String(error?.message||'PDF generation failed'));}
    });
    window.addEventListener('pagehide',()=>{rows.forEach(remove);});
    window.addEventListener('pageshow',event=>{if(event.persisted)update('Local images were cleared on navigation');});
    update();
})();
