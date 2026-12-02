(function () {
    'use strict';
    // Progressive enhancement: only exact, server-authorized, first-party GET links.
    // No form submission, AJAX action, cached personal data, or fetched script execution.
    const metaName = 'ss-admin-partial';
    const selector = '#wpbody-content';
    let content = document.querySelector(selector);
    const initial = new URL(location.href);
    const directory = initial.pathname.slice(0, initial.pathname.lastIndexOf('/') + 1);
    if (!content || !/\/wp-admin\/$/.test(directory) || !window.fetch || !window.AbortController || !window.history.pushState) return;
    function route(raw) {
        let url;
        try { url = new URL(raw, location.href); } catch (_) { return null; }
        if (url.origin !== location.origin || url.username || url.password || url.hash || !url.pathname.startsWith(directory)) return null;
        const leaf = url.pathname.slice(directory.length);
        if (!['admin.php', 'tools.php', 'options-general.php', 'edit.php'].includes(leaf)) return null;
        // Native CPT lists, editors, action/nonce links, result filters and other query parameters stay native.
        if (url.searchParams.getAll('page').length !== 1 || !/^[a-z0-9_-]+$/.test(url.searchParams.get('page'))) return null;
        const keys = Array.from(url.searchParams.keys());
        if (leaf === 'edit.php') {
            if (keys.length !== 2 || url.searchParams.getAll('post_type').length !== 1 || !/^[a-z0-9_]+$/.test(url.searchParams.get('post_type'))) return null;
        } else if (keys.length !== 1) return null;
        if (keys.some(key => key !== 'page' && key !== 'post_type')) return null;
        return url;
    }
    function marker(root, url) {
        const markers = root.querySelectorAll('meta[name="' + metaName + '"]');
        if (markers.length !== 1) return null;
        const node = markers[0], token = node.getAttribute('content');
        if (!token || !/^[A-Za-z0-9_-]{8,128}$/.test(token) || node.dataset.ssRoute !== url.pathname + url.search) return null;
        let entries;
        try { entries = JSON.parse(node.dataset.ssRoutes || 'null'); } catch (_) { return null; }
        if (!Array.isArray(entries) || entries.length < 1 || entries.length > 200) return null;
        const urls = new Set();
        for (const entry of entries) {
            if (typeof entry !== 'string') return null;
            const allowed = route(entry);
            if (!allowed || allowed.href !== entry || urls.has(allowed.href)) return null;
            urls.add(allowed.href);
        }
        if (!urls.has(url.href)) return null;
        return { token, urls, node };
    }
    const state = marker(document, initial);
    if (!state || !route(initial.href) || !document.body.classList.contains('ss-backend-ui')) return;
    function sameSet(a,b) { return a.size === b.size && Array.from(a).every(value => b.has(value)); }
    function allowed(raw) {
        const url = route(raw);
        return url && state.urls.has(url.href) ? url : null;
    }
    // Compare required assets, including non-core inline configuration. A different asset inventory
    // must receive a normal document load so WordPress/plugin initialization happens correctly.
    function inlineCode(el) {
        const text = (el.textContent || '').trim();
        if (!el.id && /^var\s+ajaxurl\s*=/.test(text) && /\bpagenow\s*=/.test(text) && /\badminpage\s*=/.test(text)) {
            return text.replace(/\b(pagenow|typenow|adminpage)\s*=\s*(['"])[a-z0-9_-]*\2/gi, '$1="[route]"');
        }
        if (el.id === 'utils-js-extra') {
            // Core's userSettings clock advances with each request; no other values are ignored.
            const match = /^var\s+userSettings\s*=\s*(\{[\s\S]*\})\s*;?$/.exec(text);
            if (match) {
                try { const value = JSON.parse(match[1]); if (value && typeof value === 'object' && Object.prototype.hasOwnProperty.call(value,'time')) { value.time='[clock]'; return JSON.stringify(value); } } catch (_) { /* compare exact text */ }
            }
        }
        return text;
    }
    function assets(root, url) {
        const out = [];
        for (const node of root.querySelectorAll('script,link[rel~="stylesheet"],style')) {
            const tag = node.localName;
            const raw = node.getAttribute(tag === 'script' ? 'src' : 'href');
            let resource = '';
            if (raw) {
                try { resource = new URL(raw,url.href).href; } catch (_) { return null; }
            }
            out.push(JSON.stringify([
                tag, node.id, resource, node.getAttribute('type') || '', node.getAttribute('media') || '',
                node.getAttribute('integrity') || '', node.getAttribute('crossorigin') || '', node.hasAttribute('async'), node.hasAttribute('defer'),
                raw ? '' : (tag === 'script' ? inlineCode(node) : (node.textContent || '').trim()),
            ]));
        }
        return JSON.stringify(out);
    }
    function urlAttribute(raw, base, kind) {
        if (!raw || raw.startsWith('#')) return kind === 'href' || kind === 'action';
        let url;
        try { url = new URL(raw,base); } catch (_) { return false; }
        if (url.username || url.password) return false;
        if (kind === 'href') return ['https:','http:','mailto:','tel:'].includes(url.protocol);
        return ['https:','http:'].includes(url.protocol) && url.origin === location.origin;
    }
    function safeContent(root, url) {
        if (!root || root.localName !== 'div') return false;
        if (root.querySelector('script,iframe,frame,frameset,object,embed,link,base,meta,style,template,noscript,svg,math,audio,video,source,track,picture')) return false;
        for (const node of [root,...root.querySelectorAll('*')]) {
            if (node.localName.includes('-') || node.namespaceURI !== 'http://www.w3.org/1999/xhtml') return false;
            for (const attr of Array.from(node.attributes)) {
                const key = attr.name.toLowerCase();
                if (key.startsWith('on') || ['srcdoc','srcset','ping','is','background','xlink:href'].includes(key)) return false;
                if (['href','src','action','formaction','poster'].includes(key) && !urlAttribute(attr.value,url.href,key==='href'?'href':(key==='action'||key==='formaction'?'action':'resource'))) return false;
                // Ordinary inline layout styles are retained; CSS capable of invoking a resource or legacy active content is not swapped.
                if (key === 'style' && /\\|\/\*|(?:url|image-set|expression)\s*\(|@import|behavior\s*:|-moz-binding/i.test(attr.value)) return false;
            }
        }
        return true;
    }
    // Keep WordPress's existing Screen Options/Help controls and their bound native listeners.
    // If either destination changes their markup, normal document navigation is required.
    function screenControls(oldRoot,newRoot) {
        const pairs=[];
        for (const id of ['screen-meta','screen-meta-links']) {
            const oldNode=oldRoot.querySelector('#'+id), newNode=newRoot.querySelector('#'+id);
            if (!!oldNode!==!!newNode) return null;
            if (oldNode) {
                if (oldNode.outerHTML!==newNode.outerHTML) return null;
                pairs.push([oldNode,newNode]);
            }
        }
        return pairs;
    }
    // Existing chrome/menu stays in place. Only current classes/attributes may change;
    // capability/menu inventory differences require a fresh native load.
    function menuChanges(root) {
        const prevShell=document.getElementById('ss-erp-admin-sidebar'), nextShell=root.querySelector('#ss-erp-admin-sidebar');
        if(!!prevShell!==!!nextShell)return null;
        if(prevShell){
            const inventory=el=>Array.from(el.querySelectorAll('a[data-ss-erp-route]')).map(a=>[a.getAttribute('href'),a.textContent.trim()]);
            if(JSON.stringify(inventory(prevShell))!==JSON.stringify(inventory(nextShell)))return null;
        }
        const prev=document.getElementById('adminmenu'), next=root.querySelector('#adminmenu');
        if (!prev || !next) return null;
        const a=Array.from(prev.querySelectorAll('li,a')), b=Array.from(next.querySelectorAll('li,a'));
        if (a.length!==b.length) return null;
        const changes=[];
        for(let i=0;i<a.length;i++) {
            if(a[i].localName!==b[i].localName || a[i].id!==b[i].id || a[i].getAttribute('href')!==b[i].getAttribute('href') || a[i].textContent.trim()!==b[i].textContent.trim()) return null;
            changes.push([a[i], b[i]]);
        }
        return changes;
    }
    function updateMenu(changes) {
        const marks=['current','wp-has-current-submenu','wp-not-current-submenu','wp-menu-open'];
        for(const [node,source] of changes) {
            marks.forEach(key=>node.classList.toggle(key,source.classList.contains(key)));
            const value=source.getAttribute('aria-current');
            if(value) node.setAttribute('aria-current',value); else node.removeAttribute('aria-current');
        }
    }
    // Inert template parsing prevents executing scripts or loading fetched resources while validating.
    function parse(html) {
        const template=document.createElement('template');
        template.innerHTML=html;
        return template.content;
    }
    async function readText(response) {
        const cap=3*1024*1024;
        const length=Number(response.headers.get('content-length'));
        if (Number.isFinite(length) && length>cap) throw Error('Response too large');
        if (!response.body || !response.body.getReader || !window.TextDecoder) {
            const text=await response.text(); if(text.length>cap) throw Error('Response too large'); return text;
        }
        const reader=response.body.getReader(), decoder=new TextDecoder();
        let size=0,result='';
        try {
            while(true) { const chunk=await reader.read(); if(chunk.done)break; size+=chunk.value.byteLength; if(size>cap)throw Error('Response too large'); result+=decoder.decode(chunk.value,{stream:true}); }
            return result+decoder.decode();
        } finally { if(size>cap) await reader.cancel().catch(()=>{}); reader.releaseLock(); }
    }
    const originalAssetSignature=assets(document,initial);
    if (!originalAssetSignature) return;
    const status=document.createElement('p');
    status.className='screen-reader-text';status.setAttribute('role','status');status.setAttribute('aria-live','polite');
    content.before(status);
    let active=initial.href,dirty=false,sequence=0,controller=null;
    function markDirty(event) {
        const node=event.target;
        if(node instanceof Element && content.contains(node) && (node.closest('form') || node.closest('[contenteditable=true]'))) dirty=true;
    }
    document.addEventListener('input',markDirty);
    document.addEventListener('change',markDirty);
    function native(url,pop=false) { if(pop || location.href===url.href) location.reload(); else location.assign(url.href); }
    async function navigate(url,pop=false) {
        const number=++sequence;
        if(controller){controller.abort();controller=null;content.removeAttribute('aria-busy');}
        if (dirty || !safeContent(content,new URL(active))) {
            if (dirty && !pop && !window.confirm('Leave this page? Unsaved changes may be lost.')) {status.textContent='Page load cancelled.';return;}
            native(url,pop);return;
        }
        controller=new AbortController();
        status.textContent='Loading administration page…';content.setAttribute('aria-busy','true');
        try {
            const response=await fetch(url.href,{method:'GET',credentials:'same-origin',cache:'no-store',redirect:'error',headers:{Accept:'text/html'},signal:controller.signal});
            if(number!==sequence)return;
            if(!response.ok || response.redirected || new URL(response.url).href!==url.href || !/^text\/html(?:\s*;|$)/i.test(response.headers.get('content-type')||'')) throw Error('Unexpected response');
            const fetched=parse(await readText(response));
            if(number!==sequence)return;
            const fresh=marker(fetched,url), roots=fetched.querySelectorAll(selector), nextContent=roots.length===1?roots[0]:null;
            if (!fresh || fresh.token!==state.token || !sameSet(fresh.urls,state.urls) || !safeContent(nextContent,url)) throw Error('Unexpected screen identity or content');
            if (assets(fetched,url)!==originalAssetSignature) throw Error('Screen requires different assets');
            const controls=screenControls(content,nextContent), menu=menuChanges(fetched);
            if (!controls || !menu)throw Error('Screen chrome changed');
            const title=fetched.querySelector('title');
            if(!title || !title.textContent.trim())throw Error('Missing title');
            // A user can edit a form while the GET is in flight. Never discard that edit silently.
            if (dirty) {
                if(pop) { native(url,true);return; }
                status.textContent='Page load cancelled because you edited this form.';return;
            }
            if (!pop) history.pushState({ssAdminPartial:true},'',url.href);
            const imported=document.importNode(nextContent,true);
            // Reuse matching native controls rather than replacing them with uninitialized copies.
            for(const [oldNode,newNode] of controls) imported.querySelector('#'+newNode.id).replaceWith(oldNode);
            content.replaceWith(imported);content=imported;
            updateMenu(menu);
            state.node.dataset.ssRoute=url.pathname+url.search;
            document.title=title.textContent.trim();active=url.href;dirty=false;
            document.dispatchEvent(new Event('ss-portal-content-ready'));
            window.scrollTo(0,0);content.setAttribute('tabindex','-1');content.focus({preventScroll:true});
            status.textContent='Administration page loaded.';
        } catch(error) {
            if(number!==sequence || error.name==='AbortError')return;
            native(url,pop);
        } finally {
            if(number===sequence) { content.removeAttribute('aria-busy');controller=null; }
        }
    }
    document.addEventListener('click',event=>{
        if(event.defaultPrevented||event.button!==0||event.metaKey||event.ctrlKey||event.shiftKey||event.altKey||!(event.target instanceof Element))return;
        const link=event.target.closest('a[href]');
        if(!link || (link.target && link.target!=='_self') || link.hasAttribute('download') || link.hasAttribute('onclick') || link.hasAttribute('data-ss-admin-native') || link.getAttribute('aria-disabled')==='true' || link.closest('form') || link.getAttribute('role')==='button' || link.relList.contains('external'))return;
        const url=allowed(link.href);
        if(!url || url.href===location.href)return;
        if(!safeContent(content,new URL(active)))return;
        event.preventDefault();navigate(url,false);
    });
    window.addEventListener('popstate',()=>{
        const url=allowed(location.href);
        if(location.href===active) {
            if(controller){++sequence;controller.abort();controller=null;content.removeAttribute('aria-busy');}
            return;
        }
        if(url) navigate(url,true); else location.reload();
    });
    // A native form submission is not intercepted. Cancel stale pending enhancement so
    // the page's ordinary browser POST/file upload is authoritative.
    document.addEventListener('submit',()=>{if(controller){++sequence;controller.abort();controller=null;content.removeAttribute('aria-busy');}},true);
})();
