from pathlib import Path
base=Path(__file__).resolve().parents[1]
api=(base/'includes/hostinger-api.php').read_text()
fn=(base/'includes/form-notifications.php').read_text()
action=(base/'includes/elementor-form-action.php').read_text()
assert "elementor_pro/forms/actions/register" in fn and "ss_form_notification" in action
assert "SparkSprint_Form_Notifications::recipient()" in api and "$address=self::SYSTEM_SENDER" in api
assert "current_user_can('manage_options')" in fn and "check_admin_referer('ss_form_notification_settings')" in fn
assert "SparkSprint_Form_Notifications::dispatching()" in api
assert "set_transient(" in fn and ">=5" in fn
assert "pre_wp_mail" not in fn and "wp_ajax" not in fn and "register_rest_route" not in fn
assert "add_error_message" in action and "get_form_settings('ss_form_kind')" in action
print('Elementor scoped system mail action, fixed internal recipient, caps and failure reporting verified.')