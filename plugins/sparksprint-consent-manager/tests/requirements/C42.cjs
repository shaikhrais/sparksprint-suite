// Independently executable acceptance contract; no runtime duplication.
module.exports = Object.freeze({
  "id": "C42",
  "requirement": "JavaScript browser inventory captures actual cookie scopes/expiry and unknowns",
  "evidence": "anonymous test cases",
  "lanes": [
    "inventory",
    "browser"
  ],
  "sources": [
    "https://wordpress.org/plugins/wp-consent-api/",
    "https://datatracker.ietf.org/doc/html/rfc6265"
  ]
});
