// Independently executable acceptance contract; no runtime duplication.
module.exports = Object.freeze({
  "id": "C16",
  "requirement": "Receipt records/CSV do not contain identity or cookie values",
  "evidence": "schema and export",
  "lanes": [
    "records",
    "wordpress"
  ],
  "sources": [
    "https://datatracker.ietf.org/doc/html/rfc6265",
    "https://wordpress.org/plugins/wp-consent-api/"
  ]
});
