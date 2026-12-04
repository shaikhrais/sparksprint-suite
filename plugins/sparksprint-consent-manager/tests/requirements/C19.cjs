// Independently executable acceptance contract; no runtime duplication.
module.exports = Object.freeze({
  "id": "C19",
  "requirement": "One active banner; competing CMP guard",
  "evidence": "plugin status and HTML",
  "lanes": [
    "browser",
    "wordpress"
  ],
  "sources": [
    "https://datatracker.ietf.org/doc/html/rfc6265",
    "https://wordpress.org/plugins/wp-consent-api/"
  ]
});
