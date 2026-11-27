# SparkSprint Suite

Custom WordPress plugins and a block theme for Spark Sprint Media Inc.

**Development / staging project:** most modules are early MVPs. They are not yet approved for production. The backup and recovery plugin has synthetic runtime checks; cloud transport requires an authorized provider adapter and isolated restore rehearsal.

## Repository layout

- `plugins/` — independent WordPress plugins, each with its own PHP entry point and documentation.
- `themes/sparksprint-agency/` — custom WordPress block theme.
- `docs/` — module inventory, sales pilot and staging guidance.
- `tools/package.py` — builds installable ZIP packages.

## Development safeguards

- Never commit customer records, website databases, backup archives, environment secrets, API keys or production configuration.
- Test plugins on a separately protected staging or local install. Do not publish or replace a live WordPress installation without a verified backup and explicit approval.
- Do not enable payment, messaging or marketing integrations with real credentials during tests.
- Backup transport cleanup must require verified destination integrity and preserve the only recoverable copy.

Refer to individual plugin README files for scope and limitations.

## Build the master manager package

Run `python3 plugins/sparksprint-manager/tools/build_bundle.py --php php --output /tmp/sparksprint-manager.zip` to generate the verified companion-module snapshot before packaging. Generated bundle payloads are deliberately excluded from version control.
