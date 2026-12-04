// Independently executable acceptance contract; no runtime duplication.
module.exports = Object.freeze({
  "id": "C49",
  "requirement": "Live cache does not serve old overlapping banner/tag",
  "evidence": "cold navigation multiple public routes",
  "lanes": [
    "browser"
  ],
  "sources": [
    "https://wordpress.org/plugins/wp-consent-api/",
    "https://developers.google.com/tag-platform/security/guides/consent?consentmode=basic"
  ]
});
