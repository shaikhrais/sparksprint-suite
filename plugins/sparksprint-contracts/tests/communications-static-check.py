#!/usr/bin/env python3
"""Structural checks only; use the PHP CLI suite for executable behavior."""
from pathlib import Path
import re

source = (Path(__file__).resolve().parent.parent / 'includes' / 'communications.php').read_text()
classes = re.findall(r"'classification' => '(requested_offer|contract_transaction|marketing)'", source)
assert classes.count('requested_offer') == 1
assert classes.count('contract_transaction') == 6
assert classes.count('marketing') == 1
assert source.count("'subject' => ") == 8
assert source.count("'body' => ") == 8
assert all(x not in source.lower() for x in ('wp_mail(', 'mail(', 'curl_', 'wp_remote_', 'http://', 'https://', 'file_put_contents('))
assert "'verification' => 'manual_report_unverified'" in source
assert all(x in source for x in ('explicit_opt_in', 'requested_by_customer', 'contract_related', 'draft_only'))
print('PASS: 8 generic draft templates; explicit classifications; no outbound API calls; manual/unverified evidence.')
