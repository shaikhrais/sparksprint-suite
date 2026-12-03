# SparkSprint production tracking cutover

State recorded 2026-12-03 UTC. Migration in progress; advertising paused.

- Site Kit Analytics remains connected to property 418893022 / G-1KPPN2LZ4Y. Its direct tag placement is disabled, verified by saved settings reading “Snippet is not inserted”. Plugin conversion tracking also reads Disabled; GA4 Enhanced Measurement still reads Enabled and must be reviewed separately.
- Facebook Chat 2.5 was configured for all pages. The obsolete plugin was deactivated, not deleted. WordPress returned Plugin deactivated and showed its Activate link.
- Meta for WooCommerce 3.7.9 remains installed and active. Exact installed tracker source was inspected read-only: its constructor checks the official `facebook_for_woocommerce_integration_pixel_enabled` filter before creating pixel/event hooks; PageView calls the server API through that tracker. Catalog synchronization has independent hooks. WPCode snippet 744 (PHP, Run Everywhere) created and saved active with the filter returning false. See `tools/production-patches/meta-tracking-isolation.php`. Activation and code readback verified; actual suppression on browser and provider remains pending. Do not infer absence of all Meta traffic from the snippet configuration alone.
- Existing snippet 742 remains active. GTM-P8FGFV2B workspace 3 has 12 draft changes, unpublished at this checkpoint. Production conversion transport remains disabled and no ads were started.

## Rollback
Disable snippet 744 to revert only the new Meta filter; optionally reactivate the legacy chat plugin only if required; restore Site Kit placement only after separate review and avoid duplicate tracking. Keep CRM and checkout intact. Prior production Updraft backup exists; restore only if necessary.

## Next gates
Verify actual anonymous browser and Meta provider event suppression, confirm GA4 property automatic tracking settings, reconcile the central ownership guard with reviewed disabled sources, and then configure the host-specific GTM loader and run consent + conversion tests. Until those checks pass, report NO-GO for advertising.
