try{self["workbox:core:7.4.0"]&&_()}catch(t){}const t=(t,...e)=>{let s=t;return e.length>0&&(s+=` :: ${JSON.stringify(e)}`),s};class e extends Error{constructor(e,s){super(t(e,s)),this.name=e,this.details=s}}try{self["workbox:routing:7.4.0"]&&_()}catch(t){}const s=t=>t&&"object"==typeof t?t:{handle:t};class n{constructor(t,e,n="GET"){this.handler=s(e),this.match=t,this.method=n}setCatchHandler(t){this.catchHandler=s(t)}}class i extends n{constructor(t,e,s){super(({url:e})=>{const s=t.exec(e.href);if(s&&(e.origin===location.origin||0===s.index))return s.slice(1)},e,s)}}class r{constructor(){this.t=new Map,this.i=new Map}get routes(){return this.t}addFetchListener(){self.addEventListener("fetch",t=>{const{request:e}=t,s=this.handleRequest({request:e,event:t});s&&t.respondWith(s)})}addCacheListener(){self.addEventListener("message",t=>{if(t.data&&"CACHE_URLS"===t.data.type){const{payload:e}=t.data,s=Promise.all(e.urlsToCache.map(e=>{"string"==typeof e&&(e=[e]);const s=new Request(...e);return this.handleRequest({request:s,event:t})}));t.waitUntil(s),t.ports&&t.ports[0]&&s.then(()=>t.ports[0].postMessage(!0))}})}handleRequest({request:t,event:e}){const s=new URL(t.url,location.href);if(!s.protocol.startsWith("http"))return;const n=s.origin===location.origin,{params:i,route:r}=this.findMatchingRoute({event:e,request:t,sameOrigin:n,url:s});let a=r&&r.handler;const o=t.method;if(!a&&this.i.has(o)&&(a=this.i.get(o)),!a)return;let c;try{c=a.handle({url:s,request:t,event:e,params:i})}catch(t){c=Promise.reject(t)}const h=r&&r.catchHandler;return c instanceof Promise&&(this.o||h)&&(c=c.catch(async n=>{if(h)try{return await h.handle({url:s,request:t,event:e,params:i})}catch(t){t instanceof Error&&(n=t)}if(this.o)return this.o.handle({url:s,request:t,event:e});throw n})),c}findMatchingRoute({url:t,sameOrigin:e,request:s,event:n}){const i=this.t.get(s.method)||[];for(const r of i){let i;const a=r.match({url:t,sameOrigin:e,request:s,event:n});if(a)return i=a,(Array.isArray(i)&&0===i.length||a.constructor===Object&&0===Object.keys(a).length||"boolean"==typeof a)&&(i=void 0),{route:r,params:i}}return{}}setDefaultHandler(t,e="GET"){this.i.set(e,s(t))}setCatchHandler(t){this.o=s(t)}registerRoute(t){this.t.has(t.method)||this.t.set(t.method,[]),this.t.get(t.method).push(t)}unregisterRoute(t){if(!this.t.has(t.method))throw new e("unregister-route-but-not-found-with-method",{method:t.method});const s=this.t.get(t.method).indexOf(t);if(!(s>-1))throw new e("unregister-route-route-not-registered");this.t.get(t.method).splice(s,1)}}let a;const o=()=>(a||(a=new r,a.addFetchListener(),a.addCacheListener()),a);function c(t,s,r){let a;if("string"==typeof t){const e=new URL(t,location.href);a=new n(({url:t})=>t.href===e.href,s,r)}else if(t instanceof RegExp)a=new i(t,s,r);else if("function"==typeof t)a=new n(t,s,r);else{if(!(t instanceof n))throw new e("unsupported-route-type",{moduleName:"workbox-routing",funcName:"registerRoute",paramName:"capture"});a=t}return o().registerRoute(a),a}function h(t){return new Promise(e=>setTimeout(e,t))}const u={googleAnalytics:"googleAnalytics",precache:"precache-v2",prefix:"workbox",runtime:"runtime",suffix:"undefined"!=typeof registration?registration.scope:""},l=t=>[u.prefix,t,u.suffix].filter(t=>t&&t.length>0).join("-"),f=t=>t||l(u.precache),w=t=>t||l(u.runtime);function d(t,e){const s=new URL(t);for(const t of e)s.searchParams.delete(t);return s.href}class p{constructor(){this.promise=new Promise((t,e)=>{this.resolve=t,this.reject=e})}}const y=new Set;try{self["workbox:strategies:7.4.0"]&&_()}catch(t){}function m(t){return"string"==typeof t?new Request(t):t}class g{constructor(t,e){this.h={},Object.assign(this,e),this.event=e.event,this.u=t,this.l=new p,this.p=[],this.m=[...t.plugins],this.v=new Map;for(const t of this.m)this.v.set(t,{});this.event.waitUntil(this.l.promise)}async fetch(t){const{event:s}=this;let n=m(t);if("navigate"===n.mode&&s instanceof FetchEvent&&s.preloadResponse){const t=await s.preloadResponse;if(t)return t}const i=this.hasCallback("fetchDidFail")?n.clone():null;try{for(const t of this.iterateCallbacks("requestWillFetch"))n=await t({request:n.clone(),event:s})}catch(t){if(t instanceof Error)throw new e("plugin-error-request-will-fetch",{thrownErrorMessage:t.message})}const r=n.clone();try{let t;t=await fetch(n,"navigate"===n.mode?void 0:this.u.fetchOptions);for(const e of this.iterateCallbacks("fetchDidSucceed"))t=await e({event:s,request:r,response:t});return t}catch(t){throw i&&await this.runCallbacks("fetchDidFail",{error:t,event:s,originalRequest:i.clone(),request:r.clone()}),t}}async fetchAndCachePut(t){const e=await this.fetch(t),s=e.clone();return this.waitUntil(this.cachePut(t,s)),e}async cacheMatch(t){const e=m(t);let s;const{cacheName:n,matchOptions:i}=this.u,r=await this.getCacheKey(e,"read"),a=Object.assign(Object.assign({},i),{cacheName:n});s=await caches.match(r,a);for(const t of this.iterateCallbacks("cachedResponseWillBeUsed"))s=await t({cacheName:n,matchOptions:i,cachedResponse:s,request:r,event:this.event})||void 0;return s}async cachePut(t,s){const n=m(t);await h(0);const i=await this.getCacheKey(n,"write");if(!s)throw new e("cache-put-with-no-response",{url:(r=i.url,new URL(String(r),location.href).href.replace(new RegExp(`^${location.origin}`),""))});var r;const a=await this.R(s);if(!a)return!1;const{cacheName:o,matchOptions:c}=this.u,u=await self.caches.open(o),l=this.hasCallback("cacheDidUpdate"),f=l?await async function(t,e,s,n){const i=d(e.url,s);if(e.url===i)return t.match(e,n);const r=Object.assign(Object.assign({},n),{ignoreSearch:!0}),a=await t.keys(e,r);for(const e of a)if(i===d(e.url,s))return t.match(e,n)}(u,i.clone(),["__WB_REVISION__"],c):null;try{await u.put(i,l?a.clone():a)}catch(t){if(t instanceof Error)throw"QuotaExceededError"===t.name&&await async function(){for(const t of y)await t()}(),t}for(const t of this.iterateCallbacks("cacheDidUpdate"))await t({cacheName:o,oldResponse:f,newResponse:a.clone(),request:i,event:this.event});return!0}async getCacheKey(t,e){const s=`${t.url} | ${e}`;if(!this.h[s]){let n=t;for(const t of this.iterateCallbacks("cacheKeyWillBeUsed"))n=m(await t({mode:e,request:n,event:this.event,params:this.params}));this.h[s]=n}return this.h[s]}hasCallback(t){for(const e of this.u.plugins)if(t in e)return!0;return!1}async runCallbacks(t,e){for(const s of this.iterateCallbacks(t))await s(e)}*iterateCallbacks(t){for(const e of this.u.plugins)if("function"==typeof e[t]){const s=this.v.get(e),n=n=>{const i=Object.assign(Object.assign({},n),{state:s});return e[t](i)};yield n}}waitUntil(t){return this.p.push(t),t}async doneWaiting(){for(;this.p.length;){const t=this.p.splice(0),e=(await Promise.allSettled(t)).find(t=>"rejected"===t.status);if(e)throw e.reason}}destroy(){this.l.resolve(null)}async R(t){let e=t,s=!1;for(const t of this.iterateCallbacks("cacheWillUpdate"))if(e=await t({request:this.request,response:e,event:this.event})||void 0,s=!0,!e)break;return s||e&&200!==e.status&&(e=void 0),e}}class v{constructor(t={}){this.cacheName=w(t.cacheName),this.plugins=t.plugins||[],this.fetchOptions=t.fetchOptions,this.matchOptions=t.matchOptions}handle(t){const[e]=this.handleAll(t);return e}handleAll(t){t instanceof FetchEvent&&(t={event:t,request:t.request});const e=t.event,s="string"==typeof t.request?new Request(t.request):t.request,n="params"in t?t.params:void 0,i=new g(this,{event:e,request:s,params:n}),r=this.q(i,s,e);return[r,this.D(r,i,s,e)]}async q(t,s,n){let i;await t.runCallbacks("handlerWillStart",{event:n,request:s});try{if(i=await this.U(s,t),!i||"error"===i.type)throw new e("no-response",{url:s.url})}catch(e){if(e instanceof Error)for(const r of t.iterateCallbacks("handlerDidError"))if(i=await r({error:e,event:n,request:s}),i)break;if(!i)throw e}for(const e of t.iterateCallbacks("handlerWillRespond"))i=await e({event:n,request:s,response:i});return i}async D(t,e,s,n){let i,r;try{i=await t}catch(r){}try{await e.runCallbacks("handlerDidRespond",{event:n,request:s,response:i}),await e.doneWaiting()}catch(t){t instanceof Error&&(r=t)}if(await e.runCallbacks("handlerDidComplete",{event:n,request:s,response:i,error:r}),e.destroy(),r)throw r}}function b(t){t.then(()=>{})}function R(){return R=Object.assign?Object.assign.bind():function(t){for(var e=1;e<arguments.length;e++){var s=arguments[e];for(var n in s)({}).hasOwnProperty.call(s,n)&&(t[n]=s[n])}return t},R.apply(null,arguments)}let q,x;const D=new WeakMap,U=new WeakMap,E=new WeakMap,C=new WeakMap,L=new WeakMap;let I={get(t,e,s){if(t instanceof IDBTransaction){if("done"===e)return U.get(t);if("objectStoreNames"===e)return t.objectStoreNames||E.get(t);if("store"===e)return s.objectStoreNames[1]?void 0:s.objectStore(s.objectStoreNames[0])}return k(t[e])},set:(t,e,s)=>(t[e]=s,!0),has:(t,e)=>t instanceof IDBTransaction&&("done"===e||"store"===e)||e in t};function N(t){return t!==IDBDatabase.prototype.transaction||"objectStoreNames"in IDBTransaction.prototype?(x||(x=[IDBCursor.prototype.advance,IDBCursor.prototype.continue,IDBCursor.prototype.continuePrimaryKey])).includes(t)?function(...e){return t.apply(j(this),e),k(D.get(this))}:function(...e){return k(t.apply(j(this),e))}:function(e,...s){const n=t.call(j(this),e,...s);return E.set(n,e.sort?e.sort():[e]),k(n)}}function B(t){return"function"==typeof t?N(t):(t instanceof IDBTransaction&&function(t){if(U.has(t))return;const e=new Promise((e,s)=>{const n=()=>{t.removeEventListener("complete",i),t.removeEventListener("error",r),t.removeEventListener("abort",r)},i=()=>{e(),n()},r=()=>{s(t.error||new DOMException("AbortError","AbortError")),n()};t.addEventListener("complete",i),t.addEventListener("error",r),t.addEventListener("abort",r)});U.set(t,e)}(t),e=t,(q||(q=[IDBDatabase,IDBObjectStore,IDBIndex,IDBCursor,IDBTransaction])).some(t=>e instanceof t)?new Proxy(t,I):t);var e}function k(t){if(t instanceof IDBRequest)return function(t){const e=new Promise((e,s)=>{const n=()=>{t.removeEventListener("success",i),t.removeEventListener("error",r)},i=()=>{e(k(t.result)),n()},r=()=>{s(t.error),n()};t.addEventListener("success",i),t.addEventListener("error",r)});return e.then(e=>{e instanceof IDBCursor&&D.set(e,t)}).catch(()=>{}),L.set(e,t),e}(t);if(C.has(t))return C.get(t);const e=B(t);return e!==t&&(C.set(t,e),L.set(e,t)),e}const j=t=>L.get(t);const O=["get","getKey","getAll","getAllKeys","count"],T=["put","add","delete","clear"],M=new Map;function P(t,e){if(!(t instanceof IDBDatabase)||e in t||"string"!=typeof e)return;if(M.get(e))return M.get(e);const s=e.replace(/FromIndex$/,""),n=e!==s,i=T.includes(s);if(!(s in(n?IDBIndex:IDBObjectStore).prototype)||!i&&!O.includes(s))return;const r=async function(t,...e){const r=this.transaction(t,i?"readwrite":"readonly");let a=r.store;return n&&(a=a.index(e.shift())),(await Promise.all([a[s](...e),i&&r.done]))[0]};return M.set(e,r),r}I=(t=>R({},t,{get:(e,s,n)=>P(e,s)||t.get(e,s,n),has:(e,s)=>!!P(e,s)||t.has(e,s)}))(I);try{self["workbox:expiration:7.4.0"]&&_()}catch(t){}const W="cache-entries",S=t=>{const e=new URL(t,location.href);return e.hash="",e.href};class A{constructor(t){this._=null,this.C=t}L(t){const e=t.createObjectStore(W,{keyPath:"id"});e.createIndex("cacheName","cacheName",{unique:!1}),e.createIndex("timestamp","timestamp",{unique:!1})}I(t){this.L(t),this.C&&function(t,{blocked:e}={}){const s=indexedDB.deleteDatabase(t);e&&s.addEventListener("blocked",t=>e(t.oldVersion,t)),k(s).then(()=>{})}(this.C)}async setTimestamp(t,e){const s={url:t=S(t),timestamp:e,cacheName:this.C,id:this.N(t)},n=(await this.getDb()).transaction(W,"readwrite",{durability:"relaxed"});await n.store.put(s),await n.done}async getTimestamp(t){const e=await this.getDb(),s=await e.get(W,this.N(t));return null==s?void 0:s.timestamp}async expireEntries(t,e){const s=await this.getDb();let n=await s.transaction(W).store.index("timestamp").openCursor(null,"prev");const i=[];let r=0;for(;n;){const s=n.value;s.cacheName===this.C&&(t&&s.timestamp<t||e&&r>=e?i.push(n.value):r++),n=await n.continue()}const a=[];for(const t of i)await s.delete(W,t.id),a.push(t.url);return a}N(t){return this.C+"|"+S(t)}async getDb(){return this._||(this._=await function(t,e,{blocked:s,upgrade:n,blocking:i,terminated:r}={}){const a=indexedDB.open(t,e),o=k(a);return n&&a.addEventListener("upgradeneeded",t=>{n(k(a.result),t.oldVersion,t.newVersion,k(a.transaction),t)}),s&&a.addEventListener("blocked",t=>s(t.oldVersion,t.newVersion,t)),o.then(t=>{r&&t.addEventListener("close",()=>r()),i&&t.addEventListener("versionchange",t=>i(t.oldVersion,t.newVersion,t))}).catch(()=>{}),o}("workbox-expiration",1,{upgrade:this.I.bind(this)})),this._}}class K{constructor(t,e={}){this.B=!1,this.k=!1,this.j=e.maxEntries,this.O=e.maxAgeSeconds,this.T=e.matchOptions,this.C=t,this.M=new A(t)}async expireEntries(){if(this.B)return void(this.k=!0);this.B=!0;const t=this.O?Date.now()-1e3*this.O:0,e=await this.M.expireEntries(t,this.j),s=await self.caches.open(this.C);for(const t of e)await s.delete(t,this.T);this.B=!1,this.k&&(this.k=!1,b(this.expireEntries()))}async updateTimestamp(t){await this.M.setTimestamp(t,Date.now())}async isURLExpired(t){if(this.O){const e=await this.M.getTimestamp(t),s=Date.now()-1e3*this.O;return void 0===e||e<s}return!1}async delete(){this.k=!1,await this.M.expireEntries(1/0)}}class F{constructor(t={}){this.cachedResponseWillBeUsed=async({event:t,request:e,cacheName:s,cachedResponse:n})=>{if(!n)return null;const i=this.P(n),r=this.W(s);b(r.expireEntries());const a=r.updateTimestamp(e.url);if(t)try{t.waitUntil(a)}catch(t){}return i?n:null},this.cacheDidUpdate=async({cacheName:t,request:e})=>{const s=this.W(t);await s.updateTimestamp(e.url),await s.expireEntries()},this.S=t,this.O=t.maxAgeSeconds,this.A=new Map,t.purgeOnQuotaError&&function(t){y.add(t)}(()=>this.deleteCacheAndMetadata())}W(t){if(t===w())throw new e("expire-custom-caches-only");let s=this.A.get(t);return s||(s=new K(t,this.S),this.A.set(t,s)),s}P(t){if(!this.O)return!0;const e=this.K(t);if(null===e)return!0;return e>=Date.now()-1e3*this.O}K(t){if(!t.headers.has("date"))return null;const e=t.headers.get("date"),s=new Date(e).getTime();return isNaN(s)?null:s}async deleteCacheAndMetadata(){for(const[t,e]of this.A)await self.caches.delete(t),await e.delete();this.A=new Map}}try{self["workbox:cacheable-response:7.4.0"]&&_()}catch(t){}class ${constructor(t={}){this.F=t.statuses,this.$=t.headers}isResponseCacheable(t){let e=!0;return this.F&&(e=this.F.includes(t.status)),this.$&&e&&(e=Object.keys(this.$).some(e=>t.headers.get(e)===this.$[e])),e}}class H{constructor(t){this.cacheWillUpdate=async({response:t})=>this.H.isResponseCacheable(t)?t:null,this.H=new $(t)}}class G extends v{async U(t,s){let n,i=await s.cacheMatch(t);if(!i)try{i=await s.fetchAndCachePut(t)}catch(t){t instanceof Error&&(n=t)}if(!i)throw new e("no-response",{url:t.url,error:n});return i}}const Z={cacheWillUpdate:async({response:t})=>200===t.status||0===t.status?t:null};function z(t,e){const s=e();return t.waitUntil(s),s}try{self["workbox:precaching:7.4.0"]&&_()}catch(t){}function Q(t){if(!t)throw new e("add-to-cache-list-unexpected-type",{entry:t});if("string"==typeof t){const e=new URL(t,location.href);return{cacheKey:e.href,url:e.href}}const{revision:s,url:n}=t;if(!n)throw new e("add-to-cache-list-unexpected-type",{entry:t});if(!s){const t=new URL(n,location.href);return{cacheKey:t.href,url:t.href}}const i=new URL(n,location.href),r=new URL(n,location.href);return i.searchParams.set("__WB_REVISION__",s),{cacheKey:i.href,url:r.href}}class V{constructor(){this.updatedURLs=[],this.notUpdatedURLs=[],this.handlerWillStart=async({request:t,state:e})=>{e&&(e.originalRequest=t)},this.cachedResponseWillBeUsed=async({event:t,state:e,cachedResponse:s})=>{if("install"===t.type&&e&&e.originalRequest&&e.originalRequest instanceof Request){const t=e.originalRequest.url;s?this.notUpdatedURLs.push(t):this.updatedURLs.push(t)}return s}}}class Y{constructor({precacheController:t}){this.cacheKeyWillBeUsed=async({request:t,params:e})=>{const s=(null==e?void 0:e.cacheKey)||this.G.getCacheKeyForURL(t.url);return s?new Request(s,{headers:t.headers}):t},this.G=t}}let J,X;async function tt(t,s){let n=null;if(t.url){n=new URL(t.url).origin}if(n!==self.location.origin)throw new e("cross-origin-copy-response",{origin:n});const i=t.clone(),r={headers:new Headers(i.headers),status:i.status,statusText:i.statusText},a=function(){if(void 0===J){const t=new Response("");if("body"in t)try{new Response(t.body),J=!0}catch(t){J=!1}J=!1}return J}()?i.body:await i.blob();return new Response(a,r)}class et extends v{constructor(t={}){t.cacheName=f(t.cacheName),super(t),this.Z=!1!==t.fallbackToNetwork,this.plugins.push(et.copyRedirectedCacheableResponsesPlugin)}async U(t,e){const s=await e.cacheMatch(t);return s||(e.event&&"install"===e.event.type?await this.V(t,e):await this.Y(t,e))}async Y(t,s){let n;const i=s.params||{};if(!this.Z)throw new e("missing-precache-entry",{cacheName:this.cacheName,url:t.url});{const e=i.integrity,r=t.integrity,a=!r||r===e;n=await s.fetch(new Request(t,{integrity:"no-cors"!==t.mode?r||e:void 0})),e&&a&&"no-cors"!==t.mode&&(this.J(),await s.cachePut(t,n.clone()))}return n}async V(t,s){this.J();const n=await s.fetch(t);if(!await s.cachePut(t,n.clone()))throw new e("bad-precaching-response",{url:t.url,status:n.status});return n}J(){let t=null,e=0;for(const[s,n]of this.plugins.entries())n!==et.copyRedirectedCacheableResponsesPlugin&&(n===et.defaultPrecacheCacheabilityPlugin&&(t=s),n.cacheWillUpdate&&e++);0===e?this.plugins.push(et.defaultPrecacheCacheabilityPlugin):e>1&&null!==t&&this.plugins.splice(t,1)}}et.defaultPrecacheCacheabilityPlugin={cacheWillUpdate:async({response:t})=>!t||t.status>=400?null:t},et.copyRedirectedCacheableResponsesPlugin={cacheWillUpdate:async({response:t})=>t.redirected?await tt(t):t};class st{constructor({cacheName:t,plugins:e=[],fallbackToNetwork:s=!0}={}){this.X=new Map,this.tt=new Map,this.et=new Map,this.u=new et({cacheName:f(t),plugins:[...e,new Y({precacheController:this})],fallbackToNetwork:s}),this.install=this.install.bind(this),this.activate=this.activate.bind(this)}get strategy(){return this.u}precache(t){this.addToCacheList(t),this.st||(self.addEventListener("install",this.install),self.addEventListener("activate",this.activate),this.st=!0)}addToCacheList(t){const s=[];for(const n of t){"string"==typeof n?s.push(n):n&&void 0===n.revision&&s.push(n.url);const{cacheKey:t,url:i}=Q(n),r="string"!=typeof n&&n.revision?"reload":"default";if(this.X.has(i)&&this.X.get(i)!==t)throw new e("add-to-cache-list-conflicting-entries",{firstEntry:this.X.get(i),secondEntry:t});if("string"!=typeof n&&n.integrity){if(this.et.has(t)&&this.et.get(t)!==n.integrity)throw new e("add-to-cache-list-conflicting-integrities",{url:i});this.et.set(t,n.integrity)}if(this.X.set(i,t),this.tt.set(i,r),s.length>0){const t=`Workbox is precaching URLs without revision info: ${s.join(", ")}\nThis is generally NOT safe. Learn more at https://bit.ly/wb-precache`;console.warn(t)}}}install(t){return z(t,async()=>{const e=new V;this.strategy.plugins.push(e);for(const[e,s]of this.X){const n=this.et.get(s),i=this.tt.get(e),r=new Request(e,{integrity:n,cache:i,credentials:"same-origin"});await Promise.all(this.strategy.handleAll({params:{cacheKey:s},request:r,event:t}))}const{updatedURLs:s,notUpdatedURLs:n}=e;return{updatedURLs:s,notUpdatedURLs:n}})}activate(t){return z(t,async()=>{const t=await self.caches.open(this.strategy.cacheName),e=await t.keys(),s=new Set(this.X.values()),n=[];for(const i of e)s.has(i.url)||(await t.delete(i),n.push(i.url));return{deletedURLs:n}})}getURLsToCacheKeys(){return this.X}getCachedURLs(){return[...this.X.keys()]}getCacheKeyForURL(t){const e=new URL(t,location.href);return this.X.get(e.href)}getIntegrityForCacheKey(t){return this.et.get(t)}async matchPrecache(t){const e=t instanceof Request?t.url:t,s=this.getCacheKeyForURL(e);if(s){return(await self.caches.open(this.strategy.cacheName)).match(s)}}createHandlerBoundToURL(t){const s=this.getCacheKeyForURL(t);if(!s)throw new e("non-precached-url",{url:t});return e=>(e.request=new Request(t),e.params=Object.assign({cacheKey:s},e.params),this.strategy.handle(e))}}const nt=()=>(X||(X=new st),X);class it extends n{constructor(t,e){super(({request:s})=>{const n=t.getURLsToCacheKeys();for(const i of function*(t,{ignoreURLParametersMatching:e=[/^utm_/,/^fbclid$/],directoryIndex:s="index.html",cleanURLs:n=!0,urlManipulation:i}={}){const r=new URL(t,location.href);r.hash="",yield r.href;const a=function(t,e=[]){for(const s of[...t.searchParams.keys()])e.some(t=>t.test(s))&&t.searchParams.delete(s);return t}(r,e);if(yield a.href,s&&a.pathname.endsWith("/")){const t=new URL(a.href);t.pathname+=s,yield t.href}if(n){const t=new URL(a.href);t.pathname+=".html",yield t.href}if(i){const t=i({url:r});for(const e of t)yield e.href}}(s.url,e)){const e=n.get(i);if(e){return{cacheKey:e,integrity:t.getIntegrityForCacheKey(e)}}}},t.strategy)}}var rt,at;self.skipWaiting(),self.addEventListener("activate",()=>self.clients.claim()),rt={},function(t){nt().precache(t)}([{url:"/build/assets/src-B0-jz3_Z.js",revision:null},{url:"/build/assets/preload-helper-BUFIMxpQ.js",revision:null},{url:"/build/assets/pos-BeUfw8EK.css",revision:null},{url:"/build/assets/main-CCp9MwNr.js",revision:null},{url:"/build/assets/inbox-YHZnZad7.js",revision:null},{url:"/build/assets/inbox-handoff-BapksElM.js",revision:null},{url:"/build/assets/inbox-CqDnYz-4.css",revision:null},{url:"/build/assets/db-B8ryDAn4.js",revision:null},{url:"/app/pos?shell=1",revision:"1798251466771"},{url:"/inbox?shell=1",revision:"1798251466771"},{url:"/images/fallback_product_image.png",revision:"1"},{url:"/icons/icon-192.png",revision:"1"},{url:"/icons/icon-512.png",revision:"1"},{url:"/icons/maskable-512.png",revision:"1"},{url:"manifest.webmanifest",revision:"e98545ff5f244b7b3952bec49c33d158"}]),function(t){const e=nt();c(new it(e,t))}(rt),self.addEventListener("activate",t=>{const e=f();t.waitUntil((async(t,e="-precache-")=>{const s=(await self.caches.keys()).filter(s=>s.includes(e)&&s.includes(self.registration.scope)&&s!==t);return await Promise.all(s.map(t=>self.caches.delete(t))),s})(e).then(t=>{}))}),c(new class extends n{constructor(t,{allowlist:e=[/./],denylist:s=[]}={}){super(t=>this.nt(t),t),this.it=e,this.rt=s}nt({url:t,request:e}){if(e&&"navigate"!==e.mode)return!1;const s=t.pathname+t.search;for(const t of this.rt)if(t.test(s))return!1;return!!this.it.some(t=>t.test(s))}}((at="/app/pos?shell=1",nt().createHandlerBoundToURL(at)),{allowlist:[/^\/app\/pos\/?$/]})),c(({url:t})=>"/app/pos/session"===t.pathname,new class extends v{constructor(t={}){super(t),this.ot=t.networkTimeoutSeconds||0}async U(t,s){let n,i;try{const e=[s.fetch(t)];if(this.ot){const t=h(1e3*this.ot);e.push(t)}if(i=await Promise.race(e),!i)throw new Error(`Timed out the network response after ${this.ot} seconds.`)}catch(t){t instanceof Error&&(n=t)}if(!i)throw new e("no-response",{url:t.url,error:n});return i}},"GET"),c(({url:t})=>t.pathname.startsWith("/ocr/"),new G({cacheName:"inbox-ocr-v1",plugins:[new F({maxEntries:8,maxAgeSeconds:31536e3}),new H({statuses:[0,200]})]}),"GET"),c(({url:t})=>t.pathname.startsWith("/build/assets/"),new G({cacheName:"pos-static-v1",plugins:[new F({maxEntries:100,maxAgeSeconds:31536e3})]}),"GET"),c(({url:t})=>t.pathname.startsWith("/storage/")||t.pathname.startsWith("/images/")||/\.(png|jpe?g|webp|gif|svg|avif)$/i.test(t.pathname),new class extends v{constructor(t={}){super(t),this.plugins.some(t=>"cacheWillUpdate"in t)||this.plugins.unshift(Z)}async U(t,s){const n=s.fetchAndCachePut(t).catch(()=>{});s.waitUntil(n);let i,r=await s.cacheMatch(t);if(r);else try{r=await n}catch(t){t instanceof Error&&(i=t)}if(!r)throw new e("no-response",{url:t.url,error:i});return r}}({cacheName:"pos-images-v1",plugins:[new F({maxEntries:200,maxAgeSeconds:2592e3}),new H({statuses:[0,200]})]}),"GET");

/* jade-share-target-sw */
/*
 * Web Share Target handler for Jade POS.
 * Appended to the generated Workbox service worker by vite.config.js.
 * It stores shared files in the same IndexedDB database/Dexie store as the app.
 */
(function () {
    'use strict';

    const DB_NAME = 'jade_pos_db';
    // Dexie stores version N as IndexedDB version N * 10. Dexie v4 = IndexedDB v40.
    const DB_VERSION = 40;
    const INBOX_STORE = 'shared_inbox';
    const INBOX_SHELL_CACHE = 'inbox-shell-v1';
    const INBOX_SHELL_URL = '/inbox?shell=1';

    function addIndex(store, name) {
        if (!store.indexNames.contains(name)) {
            store.createIndex(name, name, { unique: false });
        }
    }

    function ensureSchema(db) {
        const stores = [
            ['products', { keyPath: 'id' }, ['product_code', 'updated_at']],
            ['units', { keyPath: 'id' }, ['short_name']],
            ['settings', { keyPath: 'id' }, []],
            ['customers', { keyPath: 'id' }, ['customer_name', 'customer_type', 'updated_at']],
            ['carts', { keyPath: 'id' }, ['created_at', 'updated_at']],
            ['sales', { keyPath: 'client_uuid' }, ['created_at', 'sync_status', 'client_temp_ref']],
            ['sync_queue', { keyPath: 'client_uuid' }, ['status', 'next_attempt_at', 'created_at', 'client_temp_ref']],
            ['meta', { keyPath: 'key' }, []],
            ['shared_inbox', { keyPath: 'id', autoIncrement: true }, ['client_uuid', 'status', 'created_at']],
        ];

        stores.forEach(([name, options, indexes]) => {
            if (db.objectStoreNames.contains(name)) return;
            const store = db.createObjectStore(name, options);
            indexes.forEach((index) => addIndex(store, index));
        });
    }

    function openDb() {
        return new Promise((resolve, reject) => {
            let settled = false;
            const request = indexedDB.open(DB_NAME, DB_VERSION);

            request.onupgradeneeded = () => ensureSchema(request.result);
            request.onerror = () => {
                if (settled) return;
                settled = true;
                reject(request.error || new Error('Storage unavailable.'));
            };
            request.onblocked = () => {
                if (settled) return;
                settled = true;
                reject(new Error('Storage is busy.'));
            };
            request.onsuccess = () => {
                const db = request.result;
                if (settled) {
                    db.close();
                    return;
                }
                settled = true;
                resolve(db);
            };
        });
    }

    function makeUuid() {
        if (self.crypto && typeof self.crypto.randomUUID === 'function') {
            return self.crypto.randomUUID();
        }
        const bytes = new Uint8Array(16);
        self.crypto.getRandomValues(bytes);
        bytes[6] = (bytes[6] & 0x0f) | 0x40;
        bytes[8] = (bytes[8] & 0x3f) | 0x80;
        const hex = Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('');
        return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
    }

    function inferMime(fileName) {
        const lower = String(fileName || '').toLowerCase();
        if (/\.pdf$/.test(lower)) return 'application/pdf';
        if (/\.jpe?g$/.test(lower)) return 'image/jpeg';
        if (/\.png$/.test(lower)) return 'image/png';
        if (/\.webp$/.test(lower)) return 'image/webp';
        return 'application/octet-stream';
    }

    function fallbackFileName(mime, index) {
        if (mime === 'application/pdf') return `shared-document-${index + 1}.pdf`;
        if (mime === 'image/jpeg') return `shared-image-${index + 1}.jpg`;
        if (mime === 'image/png') return `shared-image-${index + 1}.png`;
        if (mime === 'image/webp') return `shared-image-${index + 1}.webp`;
        return `shared-file-${index + 1}`;
    }

    function cleanField(value) {
        return typeof value === 'string' ? value.trim() : '';
    }

    function buildRecords(formData) {
        const title = cleanField(formData.get('title'));
        const text = cleanField(formData.get('text'));
        const url = cleanField(formData.get('url'));
        const files = [];

        ['files', 'files[]'].forEach((fieldName) => {
            formData.getAll(fieldName).forEach((value) => {
                if (value && typeof value === 'object' && typeof value.size === 'number' && typeof value.type === 'string') {
                    files.push(value);
                }
            });
        });

        const createdAt = new Date().toISOString();
        const records = files.map((file, index) => {
            const fileName = (typeof file.name === 'string' && file.name.trim())
                ? file.name.trim()
                : fallbackFileName(file.type, index);
            const mimeType = file.type || inferMime(fileName);
            const blob = file instanceof Blob ? file : new Blob([file], { type: mimeType });

            return {
                client_uuid: makeUuid(),
                file_name: fileName,
                mime_type: mimeType,
                size: blob.size,
                source: 'share_target',
                title,
                text,
                url,
                status: 'pending',
                created_at: createdAt,
                blob,
            };
        });

        if (records.length === 0 && (title || text || url)) {
            const note = [title, text, url].filter(Boolean).join('\n');
            const blob = new Blob([note], { type: 'text/plain' });
            records.push({
                client_uuid: makeUuid(),
                file_name: title || 'Shared text',
                mime_type: 'text/plain',
                size: blob.size,
                source: 'share_target',
                title,
                text,
                url,
                status: 'pending',
                created_at: createdAt,
                blob,
            });
        }

        return records;
    }

    async function handleShareTarget(request) {
        try {
            const formData = await request.formData();
            const records = buildRecords(formData);
            if (records.length === 0) {
                throw new Error('No shared file or text was received.');
            }

            const db = await openDb();
            try {
                await new Promise((resolve, reject) => {
                    const transaction = db.transaction(INBOX_STORE, 'readwrite');
                    const store = transaction.objectStore(INBOX_STORE);
                    records.forEach((record) => store.add(record));
                    transaction.oncomplete = () => resolve();
                    transaction.onerror = () => reject(transaction.error || new Error('Could not save shared file.'));
                    transaction.onabort = () => reject(transaction.error || new Error('Could not save shared file.'));
                });
            } finally {
                db.close();
            }

            return Response.redirect(new URL('/inbox?shared=1', self.location.origin).href, 303);
        } catch (error) {
            console.warn('[share-target] Could not store shared item:', error);
            return Response.redirect(new URL('/inbox?error=share_failed', self.location.origin).href, 303);
        }
    }

    async function handleInboxNavigation(request) {
        try {
            const response = await fetch(request);
            if (response) return response;
        } catch (error) {
            // Offline: use the cached inbox shell below.
        }

        try {
            const cache = await caches.open(INBOX_SHELL_CACHE);
            const cached = await cache.match(new URL(INBOX_SHELL_URL, self.location.origin).href);
            if (cached) return cached;
        } catch (error) {
            // Cache storage can be unavailable.
        }

        return new Response(
            '<!doctype html><html><head><meta name="viewport" content="width=device-width,initial-scale=1"><title>Shared Inbox</title></head><body style="font-family:system-ui,sans-serif;padding:24px;color:#1c1917"><h1 style="color:#1E5E3A">Shared Inbox</h1><p>Inbox is offline and its page shell is not cached yet. Reconnect and open /inbox once.</p></body></html>',
            { status: 503, headers: { 'Content-Type': 'text/html; charset=UTF-8' } }
        );
    }

    self.addEventListener('install', (event) => {
        event.waitUntil((async () => {
            try {
                const shellUrl = new URL(INBOX_SHELL_URL, self.location.origin).href;
                const response = await fetch(shellUrl, { credentials: 'same-origin', cache: 'no-store' });
                if (response && response.ok) {
                    const cache = await caches.open(INBOX_SHELL_CACHE);
                    await cache.put(shellUrl, response.clone());
                }
            } catch (error) {
                // The inbox still works online if the shell could not be cached at install time.
            }
        })());
    });

    self.addEventListener('fetch', (event) => {
        const request = event.request;
        if (!request || !request.url) return;

        let url;
        try {
            url = new URL(request.url);
        } catch (error) {
            return;
        }
        if (url.origin !== self.location.origin) return;

        if (request.method === 'POST' && url.pathname === '/share-target') {
            try {
                event.respondWith(handleShareTarget(request));
            } catch (error) {
                // Another fetch listener already handled this event.
            }
            return;
        }

        if (request.method === 'GET' && request.mode === 'navigate' && url.pathname === '/inbox') {
            try {
                event.respondWith(handleInboxNavigation(request));
            } catch (error) {
                // Another fetch listener already handled this event.
            }
        }
    });
})();

