// Independently executable acceptance contract; no runtime duplication.
module.exports = Object.freeze({
  "id": "C40",
  "requirement": "Server-side optional cookies only after validated consent",
  "evidence": "Set-Cookie response metadata",
  "lanes": [
    "wordpress",
    "browser"
  ],
  "sources": [
    "https://wordpress.org/plugins/wp-consent-api/",
    "https://datatracker.ietf.org/doc/html/rfc6265"
  ]
});
