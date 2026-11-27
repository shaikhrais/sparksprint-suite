<?php
/**
 * Title: Agency homepage
 * Slug: sparksprint-agency/agency-home
 * Categories: featured, call-to-action
 * Description: Homepage layout with an audit CTA and service / industry cards. Insert explicitly into a page after review.
 */
defined('ABSPATH') || exit;
?>
<!-- wp:group {"align":"wide","className":"ss-home-hero","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide ss-home-hero">
  <!-- wp:columns {"align":"wide","verticalAlignment":"center"} -->
  <div class="wp-block-columns alignwide are-vertically-aligned-center">
    <!-- wp:column {"verticalAlignment":"center","width":"61%"} -->
    <div class="wp-block-column is-vertically-aligned-center" style="flex-basis:61%">
      <!-- wp:paragraph {"className":"ss-kicker"} -->
      <p class="ss-kicker">Digital marketing for local businesses</p>
      <!-- /wp:paragraph -->
      <!-- wp:heading {"level":1,"fontSize":"hero"} -->
      <h1 class="wp-block-heading has-hero-font-size">Clearer websites. Smarter marketing.</h1>
      <!-- /wp:heading -->
      <!-- wp:paragraph {"className":"ss-lead"} -->
      <p class="ss-lead">Build a stronger digital presence with practical strategy, thoughtful design and useful content for your business.</p>
      <!-- /wp:paragraph -->
      <!-- wp:shortcode -->[sparksprint_agency_audit_cta label="Get my free audit"]<!-- /wp:shortcode -->
      <!-- wp:paragraph {"className":"ss-hero-note"} -->
      <p class="ss-hero-note">A practical first step. No obligation.</p>
      <!-- /wp:paragraph -->
    </div>
    <!-- /wp:column -->
    <!-- wp:column {"verticalAlignment":"center"} -->
    <div class="wp-block-column is-vertically-aligned-center">
      <!-- wp:group {"className":"ss-hero-panel","layout":{"type":"default"}} -->
      <div class="wp-block-group ss-hero-panel">
        <!-- wp:paragraph {"className":"ss-kicker"} -->
        <p class="ss-kicker">Your free audit</p>
        <!-- /wp:paragraph -->
        <!-- wp:heading {"level":2,"fontSize":"large"} -->
        <h2 class="wp-block-heading has-large-font-size">Three areas to explore</h2>
        <!-- /wp:heading -->
        <!-- wp:list -->
        <ul class="wp-block-list">
          <!-- wp:list-item --><li>Website usability and calls to action</li><!-- /wp:list-item -->
          <!-- wp:list-item --><li>Local search presence and information</li><!-- /wp:list-item -->
          <!-- wp:list-item --><li>Content and customer journey ideas</li><!-- /wp:list-item -->
        </ul>
        <!-- /wp:list -->
        <!-- wp:paragraph {"className":"ss-hero-note"} -->
        <p class="ss-hero-note">We’ll focus on useful opportunities rather than promises of guaranteed results.</p>
        <!-- /wp:paragraph -->
      </div>
      <!-- /wp:group -->
    </div>
    <!-- /wp:column -->
  </div>
  <!-- /wp:columns -->
</div>
<!-- /wp:group -->

<!-- wp:group {"align":"wide","className":"ss-section","layout":{"type":"default"}} -->
<div class="wp-block-group alignwide ss-section">
  <!-- wp:paragraph {"className":"ss-kicker"} -->
  <p class="ss-kicker">What we do</p>
  <!-- /wp:paragraph -->
  <!-- wp:heading {"fontSize":"heading"} -->
  <h2 class="wp-block-heading has-heading-font-size">Make your business easier to find and understand.</h2>
  <!-- /wp:heading -->
  <!-- wp:paragraph {"className":"ss-section-intro"} -->
  <p class="ss-section-intro">Choose the support your business needs, from a stronger website to an ongoing marketing plan.</p>
  <!-- /wp:paragraph -->
  <!-- wp:columns {"className":"ss-card-grid"} -->
  <div class="wp-block-columns ss-card-grid">
    <!-- wp:column -->
    <div class="wp-block-column"><!-- wp:group {"className":"ss-service-card","layout":{"type":"default"}} -->
    <div class="wp-block-group ss-service-card">
      <!-- wp:paragraph {"className":"ss-card-index"} --><p class="ss-card-index">01 · Web</p><!-- /wp:paragraph -->
      <!-- wp:heading {"level":3} --><h3 class="wp-block-heading">Website support</h3><!-- /wp:heading -->
      <!-- wp:paragraph --><p>Thoughtful, mobile-friendly websites with clear information and useful calls to action.</p><!-- /wp:paragraph -->
    </div><!-- /wp:group --></div>
    <!-- /wp:column -->
    <!-- wp:column -->
    <div class="wp-block-column"><!-- wp:group {"className":"ss-service-card","layout":{"type":"default"}} -->
    <div class="wp-block-group ss-service-card">
      <!-- wp:paragraph {"className":"ss-card-index"} --><p class="ss-card-index">02 · Search</p><!-- /wp:paragraph -->
      <!-- wp:heading {"level":3} --><h3 class="wp-block-heading">Local visibility</h3><!-- /wp:heading -->
      <!-- wp:paragraph --><p>Review local business information, website search foundations and opportunities for clearer discovery.</p><!-- /wp:paragraph -->
    </div><!-- /wp:group --></div>
    <!-- /wp:column -->
    <!-- wp:column -->
    <div class="wp-block-column"><!-- wp:group {"className":"ss-service-card","layout":{"type":"default"}} -->
    <div class="wp-block-group ss-service-card">
      <!-- wp:paragraph {"className":"ss-card-index"} --><p class="ss-card-index">03 · Creative</p><!-- /wp:paragraph -->
      <!-- wp:heading {"level":3} --><h3 class="wp-block-heading">Content and design</h3><!-- /wp:heading -->
      <!-- wp:paragraph --><p>Useful brand-aligned graphics, website content and social media materials with a clear purpose.</p><!-- /wp:paragraph -->
    </div><!-- /wp:group --></div>
    <!-- /wp:column -->
  </div>
  <!-- /wp:columns -->
</div>
<!-- /wp:group -->

<!-- wp:group {"align":"wide","className":"ss-section ss-section--surface","layout":{"type":"default"}} -->
<div class="wp-block-group alignwide ss-section ss-section--surface">
  <!-- wp:paragraph {"className":"ss-kicker"} --><p class="ss-kicker">Who we help</p><!-- /wp:paragraph -->
  <!-- wp:heading {"fontSize":"heading"} --><h2 class="wp-block-heading has-heading-font-size">Marketing for different business needs.</h2><!-- /wp:heading -->
  <!-- wp:paragraph {"className":"ss-section-intro"} --><p class="ss-section-intro">Every business has different audiences, workflows and priorities. Our starting point is understanding yours.</p><!-- /wp:paragraph -->
  <!-- wp:columns {"className":"ss-card-grid"} -->
  <div class="wp-block-columns ss-card-grid">
    <!-- wp:column -->
    <div class="wp-block-column"><!-- wp:group {"className":"ss-industry-card","layout":{"type":"default"}} -->
      <div class="wp-block-group ss-industry-card">
        <!-- wp:heading {"level":3} --><h3 class="wp-block-heading">Healthcare clinics</h3><!-- /wp:heading -->
        <!-- wp:paragraph --><p>Clear service information, accessible navigation and content planned with the clinic’s required approvals.</p><!-- /wp:paragraph -->
      </div><!-- /wp:group --></div>
    <!-- /wp:column -->
    <!-- wp:column -->
    <div class="wp-block-column"><!-- wp:group {"className":"ss-industry-card","layout":{"type":"default"}} -->
      <div class="wp-block-group ss-industry-card">
        <!-- wp:heading {"level":3} --><h3 class="wp-block-heading">Restaurants and retail</h3><!-- /wp:heading -->
        <!-- wp:paragraph --><p>Help customers discover your location, offers, menus or products through useful digital information.</p><!-- /wp:paragraph -->
      </div><!-- /wp:group --></div>
    <!-- /wp:column -->
    <!-- wp:column -->
    <div class="wp-block-column"><!-- wp:group {"className":"ss-industry-card","layout":{"type":"default"}} -->
      <div class="wp-block-group ss-industry-card">
        <!-- wp:heading {"level":3} --><h3 class="wp-block-heading">Professional services</h3><!-- /wp:heading -->
        <!-- wp:paragraph --><p>Present your services and inquiry process clearly, so prospective clients can make informed decisions.</p><!-- /wp:paragraph -->
      </div><!-- /wp:group --></div>
    <!-- /wp:column -->
  </div>
  <!-- /wp:columns -->
</div>
<!-- /wp:group -->

<!-- wp:group {"align":"wide","className":"ss-section","layout":{"type":"default"}} -->
<div class="wp-block-group alignwide ss-section">
  <!-- wp:group {"className":"ss-audit-cta","layout":{"type":"constrained"}} -->
  <div class="wp-block-group ss-audit-cta">
    <!-- wp:paragraph {"className":"ss-kicker"} --><p class="ss-kicker">Let’s start with clarity</p><!-- /wp:paragraph -->
    <!-- wp:heading {"fontSize":"heading"} --><h2 class="wp-block-heading has-heading-font-size">Find a useful next step for your business.</h2><!-- /wp:heading -->
    <!-- wp:paragraph --><p>Request an audit, then decide what makes sense for your goals and budget.</p><!-- /wp:paragraph -->
    <!-- wp:shortcode -->[sparksprint_agency_audit_cta label="Request my free audit"]<!-- /wp:shortcode -->
  </div>
  <!-- /wp:group -->
</div>
<!-- /wp:group -->
