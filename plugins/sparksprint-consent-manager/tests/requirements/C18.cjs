// Independently executable acceptance contract; no runtime duplication.
module.exports = Object.freeze({
  "id": "C18",
  "requirement": "Consent receipt failure cannot grant tracking",
  "evidence": "unit and live",
  "lanes": [
    "records",
    "wordpress"
  ],
  "sources": [
    "https://datatracker.ietf.org/doc/html/rfc6265",
    "https://wordpress.org/plugins/wp-consent-api/"
  ]
});
