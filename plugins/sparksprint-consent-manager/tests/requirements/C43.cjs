// Independently executable acceptance contract; no runtime duplication.
module.exports = Object.freeze({
  "id": "C43",
  "requirement": "No scanner transmits cookie values or visitor identity",
  "evidence": "inspection and tests",
  "lanes": [
    "inventory"
  ],
  "sources": [
    "https://wordpress.org/plugins/wp-consent-api/",
    "https://datatracker.ietf.org/doc/html/rfc6265"
  ]
});
