// Independently executable acceptance contract; no runtime duplication.
module.exports = Object.freeze({
  "id": "C17",
  "requirement": "Unauthorized user cannot read receipts/export",
  "evidence": "WordPress roles",
  "lanes": [
    "records",
    "wordpress"
  ],
  "sources": [
    "https://datatracker.ietf.org/doc/html/rfc6265",
    "https://wordpress.org/plugins/wp-consent-api/"
  ]
});
