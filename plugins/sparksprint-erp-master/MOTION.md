# SparkSprint motion system

Central Tabler styles provide practical motion (140 ms interaction, 240 ms content, 340 ms expressive), stagger capped at 60 ms, finite animations, reduced-motion support and print-safe styles. Native controls, form submission, permissions, routing and data remain unchanged. The existing transition manager uses delayed skeleton feedback and an accessible existing busy status. No additional library or network request.

Sources: [Material 3 motion](https://m3.material.io/styles/motion/overview/how-it-works), [IBM Carbon motion](https://v10.carbondesignsystem.com/guidelines/motion/overview/), [browser performance](https://web.dev/articles/animations-guide), [reduced-motion](https://web.dev/learn/accessibility/motion).

The CSS is a small browser-native interpretation of these guidelines, not a replacement for Tabler or a reproduction of another system.

## Motion Settings

On supported ERP pages, use Motion settings near the top of the content area to choose fast, normal or relaxed speed and independently toggle the seven animation groups. The preference is stored only in local browser storage; it has no effect on accounts, access or actions. Reset restores defaults. OS reduced-motion takes priority. Turning loading motion off retains static progress feedback.
