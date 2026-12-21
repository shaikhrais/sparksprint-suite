<?php
defined( 'ABSPATH' ) || exit;

/** Read-only editor and settings guidance. Website Manager is the sole audit evidence source. */
final class SparkSprint_SEO_AI_Search_Guidance {
    public static function providers() {
        $openai = 'https://developers.openai.com/api/docs/bots';
        $claude = 'https://support.claude.com/en/articles/8896518-does-anthropic-crawl-data-from-the-web-and-how-can-site-owners-block-the-crawler';
        $perplexity = 'https://docs.perplexity.ai/docs/resources/perplexity-crawlers';
        $google = 'https://developers.google.com/search/docs/appearance/ai-features';
        $extended = 'https://developers.google.com/crawling/docs/google-extended';
        $brave = 'https://search.brave.com/help/brave-search-crawler';
        return array(
            array('ChatGPT search', 'OAI-SearchBot', 'Search discovery', 'Review public-page crawl access. Search inclusion and citations are not guaranteed.', $openai),
            array('ChatGPT user requests', 'ChatGPT-User', 'User-directed fetch', 'Not an indexing crawler; robots directives may not apply to user actions.', $openai),
            array('OpenAI training', 'GPTBot', 'Training preference', 'Owner choice independent of search. Do not enable training merely for search visibility.', $openai),
            array('Claude search', 'Claude-SearchBot', 'Search discovery', 'Review public content accessibility for search. Crawl policy alone cannot establish inclusion.', $claude),
            array('Claude user requests', 'Claude-User', 'User-directed fetch', 'Anthropic documents distinct robots control for user-directed retrieval, not proof of search indexing.', $claude),
            array('Anthropic training', 'ClaudeBot', 'Training preference', 'Owner choice independent of search and user-directed access.', $claude),
            array('Perplexity search', 'PerplexityBot', 'Search discovery', 'Review public-page access. Provider describes this crawler as search, not foundation-model training.', $perplexity),
            array('Perplexity user requests', 'Perplexity-User', 'User-directed fetch', 'User requests generally do not follow robots.txt; not an indexing crawler.', $perplexity),
            array('Google Search AI features', 'Googlebot', 'Search discovery', 'Normal Google Search eligibility and useful accessible content matter; use Search Console for verified indexing evidence.', $google),
            array('Gemini (non-Search)', 'Google-Extended', 'Training and non-Search grounding preference', 'A policy token, not a separate crawler. It governs both specified training and non-Search grounding without changing Google Search ranks.', $extended),
            array('Brave Search / AI answers', '', 'Search discovery', 'Brave documents no dedicated crawler user agent. It does not crawl URLs disallowed to Googlebot; Googlebot access is a prerequisite, not Brave access evidence.', $brave),
        );
    }

    /** Saved sitemap status only; never equate child-map counts with indexed pages. */
    public static function sitemap_summary( $state ) {
        if ( ! is_array( $state ) || ! is_string( $state['sitemap_checked'] ?? null ) || false === strtotime( $state['sitemap_checked'] ) )
            return 'Sitemap and robots.txt: no saved Website Manager audit. Run its sitemap/robots check.';
        $stamp = gmdate( 'Y-m-d H:i', strtotime( $state['sitemap_checked'] ) ) . ' UTC';
        $found = array();
        foreach ( array('wp-sitemap.xml', 'sitemap_index.xml', 'sitemap.xml') as $name ) {
            $map = $state['sitemaps'][$name] ?? null;
            if ( is_array( $map ) && 200 === ( $map['status'] ?? null ) && in_array( $map['type'] ?? '', array('sitemapindex','urlset'), true ) )
                $found[] = $name . ' (' . $map['type'] . ')';
        }
        $robots = $state['sitemaps']['robots.txt'] ?? null;
        $robots_status = is_array($robots) && 200 === ($robots['status'] ?? null) ? 'robots.txt had HTTP 200' : 'robots.txt HTTP 200 not established';
        return 'Saved sitemap audit ' . $stamp . ': ' . ($found ? implode(', ', $found) : 'No valid sitemap endpoint in saved checks') . '; ' . $robots_status . '. Historical evidence only; sitemap presence does not establish indexing or page inclusion.';
    }

    public static function state() {
        if ( ! current_user_can( 'manage_options' ) || ! class_exists( 'SparkSprint_Website_Manager' ) ) return array();
        $state = get_option( SparkSprint_Website_Manager::OPTION, array() );
        return is_array( $state ) ? $state : array();
    }

    public static function audit_url() {
        return current_user_can('manage_options') && class_exists('SparkSprint_Website_Manager')
            ? admin_url('tools.php?page=sparksprint-website-performance#ss-ai-search-visibility') : '';
    }

    /** Reuse the existing audit decisions; never calculate a new robots policy here. */
    public static function annotated_providers( $state ) {
        $providers = self::providers();
        $policies = array();
        if ( is_string( $state['sitemap_checked'] ?? null ) && false !== strtotime( $state['sitemap_checked'] )
            && 200 === ( $state['sitemaps']['robots.txt']['status'] ?? null ) ) {
            foreach ( (array) ($state['sitemaps']['robots.txt']['crawler_policies'] ?? array()) as $row ) {
                if ( is_array( $row ) && is_string( $row[0] ?? null ) ) $policies[$row[0]] = $row;
            }
        }
        foreach ( $providers as &$provider ) {
            $provider[5] = 'Policy not measured here; actual crawl unknown.';
            $token = $provider[1];
            if ( '' === $token ) {
                $provider[5] = 'Brave policy not directly measured; actual crawl unknown.';
                continue;
            }
            $row = $policies[$token] ?? null;
            if ( ! is_array( $row ) ) continue;
            if ( is_int( $row[2] ?? null ) && is_int( $row[3] ?? null ) && $row[2] >= 0 && $row[3] >= 0 ) {
                $provider[5] = 'Saved robots sample: ' . $row[2] . ' paths allowed, ' . $row[3] . ' disallowed. Not this page’s verified policy or access.';
            } elseif ( in_array( $row[4] ?? '', array('Advisory only: Allowed','Advisory only: Disallowed'), true ) ) {
                $provider[5] = 'Saved robots homepage advisory only; actual user access unknown.';
            }
        }
        unset( $provider );
        return $providers;
    }

    public static function editor_summary() {
        $state = self::state();
        return array(
            'summary' => 'AI search visibility: ChatGPT, Claude, Perplexity, Google/Gemini and Brave. Saved SEO checks are readiness indicators, not verified AI citations. Use accurate titles, descriptions, clear service information, accessible text and appropriate internal links. Keep private pages excluded. Actual crawl and citations unknown here; model-training settings are separate owner choices.',
            'sitemap' => self::sitemap_summary( $state ),
            'providers' => self::annotated_providers( $state ),
            'audit_url' => self::audit_url(),
        );
    }

    /** Actual SEO settings entry point, no persistence or new action handlers. */
    public static function render() {
        if ( ! current_user_can( 'manage_options' ) ) return;
        $data = self::editor_summary();
        echo '<section class="sparkseo-card" id="sparkseo-ai-search-visibility"><h2>AI search visibility</h2><p>' . esc_html($data['summary']) . '</p><p>' . esc_html($data['sitemap']) . '</p>';
        if ($data['audit_url']) echo '<p><a class="button" href="' . esc_url($data['audit_url']) . '">Review crawler policy and rendered metadata in Website Audit</a></p>';
        echo '<p>Read-only references. No forced crawl, robots.txt changes or search-provider requests. Search crawler policy is not actual crawler activity; use verified access logs or authorized provider evidence.</p>';
        echo self::providers_markup($data['providers']);
        echo '</section>';
    }

    public static function providers_markup( $providers ) {
        $html = '<ul>';
        foreach ($providers as $row) {
            $html .= '<li><strong>' . esc_html($row[0]) . '</strong> (' . esc_html($row[2]) . ')';
            if ($row[1]) $html .= ': <code>' . esc_html($row[1]) . '</code>';
            $html .= '<br>' . esc_html($row[3]) . '<br>' . esc_html($row[5] ?? 'Policy not measured here.') . ' <a href="' . esc_url($row[4]) . '" target="_blank" rel="noopener noreferrer">Official guidance</a></li>';
        }
        return $html . '</ul>';
    }
}
