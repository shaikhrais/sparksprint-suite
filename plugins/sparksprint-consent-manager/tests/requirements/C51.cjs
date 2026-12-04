// Independently executable acceptance contract; no runtime duplication.
module.exports = Object.freeze({
  "id": "C51",
  "requirement": "All versioned code builds on main, no secrets",
  "evidence": "CI + source review",
  "lanes": [
    "ci",
    "manual"
  ],
  "sources": [
    "https://wordpress.org/plugins/wp-consent-api/",
    "https://developers.google.com/tag-platform/security/guides/consent?consentmode=basic"
  ]
});
