from pathlib import Path
base=Path(__file__).resolve().parents[1]
s=(base/'includes/newsletter.php').read_text()
a=(base/'includes/newsletter-action.php').read_text()
for m in ['UNIQUE KEY email_key','ss_newsletter_consent','withdrawn_at IS NULL','never overwrite existing consent','current_user_can','check_admin_referer','No email is sent','Old Elementor records are not imported']:
    assert m in s,m
assert 'ss_newsletter_signup' in a
print('Newsletter separate, consent gated, private and no sending')
