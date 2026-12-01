const CACHE='attendance-static-v2';
const STATIC=['assets/default.svg','assets/icon-192.png','assets/icon-512.png','offline.html'];
self.addEventListener('install',e=>e.waitUntil(caches.open(CACHE).then(c=>c.addAll(STATIC))));
self.addEventListener('activate',e=>e.waitUntil(caches.keys().then(keys=>Promise.all(keys.filter(k=>k.startsWith('attendance-')&&k!==CACHE).map(k=>caches.delete(k))))));
self.addEventListener('fetch',e=>{if(e.request.method!=='GET')return;const url=new URL(e.request.url);if(url.origin!==self.location.origin)return;if(STATIC.some(p=>url.href===new URL(p,self.registration.scope).href)){e.respondWith(caches.match(e.request).then(r=>r||fetch(e.request)));}else if(e.request.mode==='navigate'){e.respondWith(fetch(e.request).catch(()=>caches.match('offline.html')));}});
