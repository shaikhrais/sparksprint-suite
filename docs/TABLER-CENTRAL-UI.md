# Central UI: Tabler 1.7.5

ERP Master owns the single vendor CSS asset. The exact npm release is verified by SHA-512 and transformed at build time to limit CSS to SparkSprint private workspace content. MIT notice is included. No external CDN or new runtime framework. The Portal's existing component library and all six role workspaces use the shared design via the compatibility adapter; native admin content is scoped separately. WordPress core recovery pages, Elementor/public marketing site, data schema and role checks remain unchanged.

The first migration applies genuine Tabler CSS and uses its card, button, badge, table, form, navigation, avatar and alert classes on established module markup. This is not a claim that all module-specific charts, calendar or complex forms have been rewritten as dedicated Tabler widgets. Existing workflows and safe Fetch navigation remain authoritative. Further conversion follows visual regression review, not blanket DOM replacements.

## Build
Run `bash tools/tabler-build/build.sh` then `python3 tools/package.py <directory>`. CI verifies 35 plugin activations and all canonical native destinations and produces authenticated role screenshots and a review PDF. Existing installations update ERP Master and Portal as a tested pair. Do not publish an unverified build.
