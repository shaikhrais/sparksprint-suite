"""Synthetic policy acceptance model, not a runtime dialer or provider test.

No network, credentials, phone numbers, or database access. Illustrates required
future release gates; the real PHP/voice service must independently implement
and verify these rules before activation.
"""
from dataclasses import dataclass, replace
from datetime import datetime
from zoneinfo import ZoneInfo
import unittest


@dataclass(frozen=True)
class Scenario:
    provider_verified: bool = False
    spend_approved: bool = False
    assigned: bool = False
    permission_current: bool = False
    number_matches: bool = False
    suppressed: bool = False
    jurisdiction_reviewed: bool = False
    recipient_tz: str = ""
    human_approved: bool = False
    duplicate_attempt: bool = False
    ai_outbound: bool = False
    holiday: bool = False


def callback_decision(s, now):
    if s.ai_outbound:
        return "blocked_ai_outbound"
    if s.suppressed:
        return "blocked_opt_out"
    if not (s.permission_current and s.number_matches):
        return "blocked_permission"
    if not (s.provider_verified and s.spend_approved and s.assigned and
            s.jurisdiction_reviewed and s.human_approved):
        return "blocked_release_gate"
    if s.duplicate_attempt:
        return "blocked_duplicate"
    if not s.recipient_tz or now.tzinfo is None:
        return "blocked_timezone"
    try:
        local = now.astimezone(ZoneInfo(s.recipient_tz))
    except (ValueError, KeyError):
        return "blocked_timezone"
    if local.weekday() > 4 or not 10 <= local.hour < 17 or s.holiday:
        return "blocked_hours"
    return "manual_review_ready_simulation_only"


def inbound_decision(ai_choice, human_requested=False, sensitive=False,
                     service_failed=False, human_available=True):
    if ai_choice is not True or human_requested or sensitive or service_failed:
        return "human_handoff" if human_available else "callback_request_only"
    return "limited_ai_assistance_simulation_only"


class SimulatedPolicyTests(unittest.TestCase):
    def setUp(self):
        self.ok = Scenario(
            provider_verified=True, spend_approved=True, assigned=True,
            permission_current=True, number_matches=True, jurisdiction_reviewed=True,
            recipient_tz="America/Toronto", human_approved=True,
        )
        self.now = datetime.fromisoformat("2026-11-27T16:00:00+00:00")

    def test_default_blocks(self):
        self.assertTrue(callback_decision(Scenario(), self.now).startswith("blocked"))

    def test_eligible_only_returns_manual_ready(self):
        self.assertEqual(callback_decision(self.ok, self.now),
                         "manual_review_ready_simulation_only")

    def test_missing_release_gates(self):
        for field in ("provider_verified", "spend_approved", "assigned",
                      "jurisdiction_reviewed", "human_approved"):
            with self.subTest(field=field):
                self.assertEqual(callback_decision(replace(self.ok, **{field: False}), self.now),
                                 "blocked_release_gate")

    def test_consent_number_and_suppression(self):
        for field in ("permission_current", "number_matches"):
            self.assertEqual(callback_decision(replace(self.ok, **{field: False}), self.now),
                             "blocked_permission")
        self.assertEqual(callback_decision(replace(self.ok, suppressed=True), self.now),
                         "blocked_opt_out")

    def test_duplicate_and_ai(self):
        self.assertEqual(callback_decision(replace(self.ok, duplicate_attempt=True), self.now),
                         "blocked_duplicate")
        self.assertEqual(callback_decision(replace(self.ok, ai_outbound=True), self.now),
                         "blocked_ai_outbound")

    def test_timezone_and_hours(self):
        for zone in ("", "not/a/timezone"):
            self.assertEqual(callback_decision(replace(self.ok, recipient_tz=zone), self.now),
                             "blocked_timezone")
        for day in ("2026-11-27T14:00:00+00:00", "2026-11-27T22:00:00+00:00",
                    "2026-11-28T16:00:00+00:00"):
            self.assertEqual(callback_decision(self.ok, datetime.fromisoformat(day)),
                             "blocked_hours")
        self.assertEqual(callback_decision(replace(self.ok, holiday=True), self.now),
                         "blocked_hours")

    def test_ai_disclosure_choice_and_handoff(self):
        self.assertEqual(inbound_decision(True), "limited_ai_assistance_simulation_only")
        self.assertEqual(inbound_decision(None), "human_handoff")
        self.assertEqual(inbound_decision(False), "human_handoff")
        for field in ("human_requested", "sensitive", "service_failed"):
            self.assertEqual(inbound_decision(True, **{field: True}), "human_handoff")
        self.assertEqual(inbound_decision(None, human_available=False),
                         "callback_request_only")


if __name__ == "__main__":
    unittest.main(verbosity=2)
