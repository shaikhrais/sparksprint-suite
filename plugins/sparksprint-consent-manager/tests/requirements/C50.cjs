// Independently executable acceptance contract; no runtime duplication.
module.exports = Object.freeze({
  "id": "C50",
  "requirement": "Rollback preserves WordPress login, forms and consent defaults",
  "evidence": "reviewed documented procedure",
  "lanes": [
    "wordpress",
    "manual"
  ],
  "sources": [
    "https://wordpress.org/plugins/wp-consent-api/",
    "https://developers.google.com/tag-platform/security/guides/consent?consentmode=basic"
  ]
});
