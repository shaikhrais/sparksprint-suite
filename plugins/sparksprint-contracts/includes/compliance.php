<?php
namespace SparkSprint\Contracts;
defined('ABSPATH') || exit;
final class Compliance {
    public static function references(): array {
        return [
            ['Ontario Electronic Commerce Act, 2000 (ss. 3, 5–12)','https://www.ontario.ca/laws/statute/00e17','Voluntary electronic transactions, accessible records and electronic signatures. Special documents excluded.'],
            ['Personal Information Protection and Electronic Documents Act (PIPEDA)','https://laws-lois.justice.gc.ca/eng/acts/P-8.6/','Limit personal data, disclose purposes, safeguard records, retain only as necessary and manage access.'],
            ['Canada’s Anti-Spam Legislation (CASL), s. 6','https://laws-lois.justice.gc.ca/eng/acts/E-1.6/section-6.html','Separate transactional and marketing messages; check permitted basis, sender identification, unsubscribe and suppression before sending.'],
            ['Copyright Act, s. 13','https://laws-lois.justice.gc.ca/eng/acts/C-42/section-13.html','Specify exact ownership, written assignment or licence, third-party rights and source-file terms.'],
            ['Canada Evidence Act, ss. 31.1–31.8 (where applicable)','https://laws-lois.justice.gc.ca/eng/acts/C-5/','Evidence of authenticity and system integrity; preserve exact versions, signer, timestamps and backups.'],
            ['Competition Act – deceptive marketing','https://competition-bureau.canada.ca/en/deceptive-marketing-practices','Accurate offers, clear total prices and conditions; no fabricated reviews or guaranteed results.'],
            ['Excise Tax Act / GST/HST','https://www.canada.ca/en/revenue-agency/services/tax/businesses/topics/gst-hst-businesses.html','Disclose applicable taxes and invoices; confirm registration, place of supply and rate independently.'],
            ['Ontario consumer protection laws, where applicable','https://www.ontario.ca/page/consumer-protection-laws-ontario','Business-use templates only. Do not issue them to personal/household consumers without separately reviewed terms.'],
            ['Ontario PHIPA (where applicable)','https://www.ontario.ca/laws/statute/04p03','Healthcare clients: exclude patient data unless a separately reviewed privacy and security agreement exists.'],
        ];
    }
}
