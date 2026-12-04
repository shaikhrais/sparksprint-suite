// Independently executable acceptance contract; no runtime duplication.
module.exports = Object.freeze({
  "id": "C30",
  "requirement": "GA4 cookie identity and expiration match documented configuration",
  "evidence": "browser metadata",
  "lanes": [
    "browser",
    "wordpress"
  ],
  "sources": [
    "https://developers.google.com/tag-platform/security/guides/consent?consentmode=basic",
    "https://datatracker.ietf.org/doc/html/rfc6265"
  ]
});
