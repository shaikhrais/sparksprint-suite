// Independently executable acceptance contract; no runtime duplication.
module.exports = Object.freeze({
  "id": "C29",
  "requirement": "No optional cookie before choice or after reject",
  "evidence": "browser cookie metadata",
  "lanes": [
    "browser",
    "wordpress"
  ],
  "sources": [
    "https://developers.google.com/tag-platform/security/guides/consent?consentmode=basic",
    "https://datatracker.ietf.org/doc/html/rfc6265"
  ]
});
