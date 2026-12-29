// ==============================================================================
// APNA KAROBAR - SERVICE WORKER RETIREMENT & AUTO-CACHE PURGE
// Unregisters itself and completely purges all caches to ensure 100% direct MySQL connection
// ==============================================================================

self.addEventListener('install', (event) => {
  self.skipWaiting();
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((cacheNames) => {
      return Promise.all(cacheNames.map((cache) => caches.delete(cache)));
    }).then(() => {
      return self.registration.unregister();
    }).then(() => {
      return self.clients.claim();
    })
  );
});

self.addEventListener('fetch', (event) => {
  // Pass-through: Zero interference with network or API requests
  return;
});


