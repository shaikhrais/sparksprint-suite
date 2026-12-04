import {readFileSync} from 'node:fs';
import assert from 'node:assert/strict';
const css=readFileSync(new URL('../assets/consent.css',import.meta.url),'utf8');
const js=readFileSync(new URL('../assets/consent.js',import.meta.url),'utf8');
const php=readFileSync(new URL('../sparksprint-consent-manager.php',import.meta.url),'utf8');
const raw=php.match(/<section id="sscm-root"[\s\S]*?<\/section>/)?.[0];
assert.ok(raw,'Actual PHP banner template is required');
export function fixture(layout,rootFont,brand,options={}){
  const banner=raw
    .replace("<?php echo esc_attr($s['layout']); ?>",layout)
    .replace("<?php echo esc_html($s['title']); ?>",'Your privacy choices')
    .replace("<?php echo esc_html($s['message']); ?>",'We use essential cookies. You can choose whether to allow optional statistics and marketing.')
    .replace("<?php esc_attr_e('Privacy preferences','sparksprint-consent-manager'); ?>",'Privacy preferences')
    .replace("<?php echo esc_url(get_privacy_policy_url()); ?>",'#privacy-policy')
    .replace("<?php esc_html_e('Privacy policy','sparksprint-consent-manager'); ?>",'Privacy policy')
    .replace("<?php echo esc_url($cookie_policy); ?>",'#cookie-policy')
    .replace("<?php esc_html_e('Cookie policy and declaration','sparksprint-consent-manager'); ?>",'Cookie policy and declaration')
    .replace(/<\?php[\s\S]*?\?>/g,'');
  // All requests are fulfilled locally or aborted. No production or provider traffic.
  return `<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <style>html{font-size:${rootFont}%}body{margin:0}main{min-height:80vh;padding:1rem}</style><style>${css}</style><style>#sscm-root{--sscm-brand:${brand}}</style>
  <main><button id="page-action">Page action</button><h1>Example page</h1><p id="privacy-policy">Privacy policy example</p><p id="cookie-policy">Cookie policy example</p></main><button id="footer-action">Footer action</button>${banner}
  <script>const granted={};window.__sscmFixtureConsent=granted;window.wp_set_consent=(category,value)=>{granted[category]=value};window.wp_has_consent=category=>granted[category]==='allow';window.SSCM_CONFIG=${JSON.stringify({cookie:'sscm_fixture',days:180,policy:'1',trackerContext:false,ga4:'',record:null,...options})};</script><script>${js.replaceAll('</script','<\\/script')}</script></html>`;
}
