// Independently executable acceptance contract; no runtime duplication.
module.exports = Object.freeze({
  "id": "C39",
  "requirement": "Third-party embedded resources follow registered consent category",
  "evidence": "browser QA",
  "lanes": [
    "inventory",
    "browser"
  ],
  "sources": [
    "https://wordpress.org/plugins/wp-consent-api/",
    "https://datatracker.ietf.org/doc/html/rfc6265"
  ]
});
