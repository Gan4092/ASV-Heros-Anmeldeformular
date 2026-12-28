const prefix='asv-heros:'+self.registration.scope+':'
const version=prefix+'6.2'
const files=['index.html','manifest.webmanifest','icon-192.png','icon-512.png','icon-180.png?v=2'].map(f=>new URL(f,self.registration.scope).href)
self.addEventListener('install',event=>event.waitUntil(caches.open(version).then(cache=>cache.addAll(files.map(url=>new Request(url,{cache:'reload'}))))))
self.addEventListener('activate',event=>event.waitUntil((async()=>{
 for(const key of await caches.keys())if(key.startsWith(prefix)&&key!==version)await caches.delete(key)
 await self.clients.claim()
})()))
self.addEventListener('fetch',event=>{
 if(event.request.method!=='GET')return
 const url=event.request.url===self.registration.scope?files[0]:event.request.url
 if(!files.includes(url))return
 event.respondWith(caches.open(version).then(async cache=>(await cache.match(url))||fetch(event.request)))
})
