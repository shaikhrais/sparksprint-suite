// Independently executable acceptance contract; no runtime duplication.
module.exports = Object.freeze({
  "id": "C20",
  "requirement": "All optional provider tags absent from fresh HTML",
  "evidence": "anonymous network & raw HTML",
  "lanes": [
    "browser",
    "wordpress"
  ],
  "sources": [
    "https://datatracker.ietf.org/doc/html/rfc6265",
    "https://wordpress.org/plugins/wp-consent-api/"
  ]
});
