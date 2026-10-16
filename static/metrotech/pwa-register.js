/* Install support, without offline caching of personal HR information. */
if ("serviceWorker" in navigator && window.isSecureContext) {
  window.addEventListener("load", () => {
    navigator.serviceWorker.register("/metrotech/pwa/sw.js", {
      scope: "/metrotech/"
    }).catch(() => { /* Install remains optional; never block HRM. */ });
  });
}
