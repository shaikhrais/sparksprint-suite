// Independently executable acceptance contract; no runtime duplication.
module.exports = Object.freeze({
  "id": "C52",
  "requirement": "Audit output separates cookie creation, requests, measurement receipts; tests don't stop at first failure",
  "evidence": "per-state data with timestamp/phase",
  "lanes": [
    "report",
    "manual"
  ],
  "sources": [
    "https://wordpress.org/plugins/wp-consent-api/",
    "https://developers.google.com/tag-platform/security/guides/consent?consentmode=basic"
  ]
});
