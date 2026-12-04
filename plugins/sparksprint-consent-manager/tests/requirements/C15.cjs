// Independently executable acceptance contract; no runtime duplication.
module.exports = Object.freeze({
  "id": "C15",
  "requirement": "Receipt log respects retention and capacity",
  "evidence": "database fixtures and admin",
  "lanes": [
    "records",
    "wordpress"
  ],
  "sources": [
    "https://datatracker.ietf.org/doc/html/rfc6265",
    "https://wordpress.org/plugins/wp-consent-api/"
  ]
});
