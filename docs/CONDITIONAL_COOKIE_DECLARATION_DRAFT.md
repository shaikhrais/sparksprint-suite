# Conditional WordPress/WooCommerce cookie declaration — draft
Reviewed 2026-12-04. The existing published ten-row declaration remains unchanged. This draft adds **vendor-documented conditional** cookie families for installed WordPress and WooCommerce; they have not all been directly observed on SparkSprint. Do not state exact live scope or duration until measured. Do not collect values, tokens, IDs, customer information or scan private URLs.

## Essential conditional visitor cookies
| Name/family | Category | Provider | When used | Vendor documented duration | Purpose/evidence |
|---|---|---|---|---|---|
| wordpress_logged_in_[hash] | Necessary | WordPress | Signed-in users | Session normally; remember-me default login lifetime 14 days, configurable | Maintains user sign-in. Vendor documented; live signed-in admin functional observation only. |
| wordpress_[hash], wordpress_sec_[hash] | Necessary | WordPress | Authentication/admin context | Session or remembered login, configurable | Supports secure authenticated administration. Vendor documented; no auth cookie values inspected. |
| wordpress_test_cookie | Necessary | WordPress | Login page where applicable | Temporary session | Checks whether browser supports cookies; vendor documented. |
| wp_lang | Necessary for selected login language | WordPress | User selects login language | Session | Remembers chosen login language; vendor documented, feature conditional. |
| woocommerce_cart_hash | Necessary | WooCommerce | Shopping cart changes | Session | Recognizes cart state changes; vendor documented, not yet observed on live cart. |
| woocommerce_items_in_cart | Necessary | WooCommerce | Shopping cart changes | Session | Tracks whether cart contents change; vendor documented, not yet observed on live cart. |
| wp_woocommerce_session_[suffix] | Necessary | WooCommerce | Active shopping cart/session | Two days by vendor default | Links browser's cart to store-side session; vendor documented, actual deployment configurable. |

## Optional feature-dependent families — review before adding
| Name/family | Purpose | Vendor duration | Status |
|---|---|---|---|
| woocommerce_recently_viewed | Recently viewed products widget | Session | Do not assume widget active or classify as essential; verify feature and preferences gating. |
| store_notice[notice id] | Remembers dismissal of store notice | Session | Only if enabled and used; review feature. |
| wp-settings-[UID] / wp-settings-time-[UID] | Admin UI preferences | Configurable; verify actual | Admin-only or authenticated preferences; not a general anonymous visitor cookie. |
| comment_author_[hash], comment_author_email_[hash], comment_author_url_[hash] | Remembers commenter information | Under one year by vendor description | Only if blog commenting enabled and visitor opts into saving details; verify. Not essential prior to a visitor choice. |
| WooCommerce admin suggestion cookies, tk_ai | Dashboard suggestions/usage tracking | Feature-dependent | Admin context only; do not imply public cookie use; tk_ai optional if enabled. |

## Proposed public wording
When you sign in or use the shopping cart, WordPress and WooCommerce may set necessary cookies to maintain authentication, language selection, cart contents and a cart session. These cookies are used only when the relevant features are accessed. The names above are documented by the software vendors; durations may vary with site configuration. Optional preferences are not treated as essential merely because a plugin is installed.

The existing declaration’s observed cookie rows remain separate. Do not publish unsupported claims about exact cookie properties. This draft is not a consent-law certification and does not establish complete conditional inventory or strict C42/C44 acceptance.

Official sources:
- [WooCommerce cookies](https://woocommerce.com/document/woocommerce-cookies/)
- [WordPress cookies](https://developer.wordpress.org/advanced-administration/wordpress/cookies/)
- [WordPress authentication cookie duration](https://developer.wordpress.org/reference/functions/wp_set_auth_cookie/)

## Owner-approved inventory rows (20:29 UTC)
Owner approved the seven conditional families on 2026-12-04. Append these exact six-field rows to the existing ten (do not replace, and do not add the optional/admin candidate list). The plugin accepts pipe-separated fields and known categories; every row clearly distinguishes vendor documentation from live observation. Capture existing settings text for rollback before saving; no other settings changed.
```text
wordpress_logged_in_[hash] | necessary | WordPress | sparksprint.ca (sign-in; scope not measured) | Vendor default: session or 14-day remembered login; configurable | Vendor-documented conditional cookie that maintains user sign-in; not independently observed.
wordpress_[hash], wordpress_sec_[hash] | necessary | WordPress | sparksprint.ca (login/admin; scope not measured) | Vendor default: session or remembered login; configurable | Vendor-documented conditional authentication cookies; not independently observed.
wordpress_test_cookie | necessary | WordPress | sparksprint.ca (login; scope not measured) | Vendor-documented temporary session | Vendor-documented check for browser cookie support on login; not independently observed.
wp_lang | necessary | WordPress | sparksprint.ca (login; scope not measured) | Vendor-documented session | Vendor-documented conditional cookie used when a visitor selects a login language; not independently observed.
woocommerce_cart_hash | necessary | WooCommerce | sparksprint.ca (cart; scope not measured) | Vendor-documented session | Vendor-documented conditional cart-state cookie used when cart contents change; not independently observed.
woocommerce_items_in_cart | necessary | WooCommerce | sparksprint.ca (cart; scope not measured) | Vendor-documented session | Vendor-documented conditional cart-state cookie; not independently observed.
wp_woocommerce_session_[suffix] | necessary | WooCommerce | sparksprint.ca (cart; scope not measured) | Vendor default: two days; configurable | Vendor-documented conditional cookie links browser cart to store session; not independently observed.
```
