import contextlib
import io
import json
import os
import tempfile
import unittest
from pathlib import Path
from unittest.mock import MagicMock, patch

from stress_test import RefreshingBearerToken
import stress_test


class StressTestTests(unittest.TestCase):
    def test_refreshes_access_token_and_rotates_refresh_token(self) -> None:
        response = MagicMock()
        response.__enter__.return_value = response
        response.read.return_value = b'{"access_token":"access-1","refresh_token":"refresh-2","expires_in":300}'
        token = RefreshingBearerToken("http://127.0.0.1/token", "web-client", "refresh-1")

        with patch("stress_test.urllib.request.urlopen", return_value=response) as open_url:
            self.assertEqual(token.get_access_token(), "access-1")
            self.assertEqual(token.get_access_token(), "access-1")

        self.assertEqual(token.refresh_token, "refresh-2")
        open_url.assert_called_once()
        request = open_url.call_args.args[0]
        self.assertEqual(request.full_url, "http://127.0.0.1/token")
        self.assertIn(b"grant_type=refresh_token", request.data)

    def test_report_summarizes_requests_without_writing_the_bearer_token(self) -> None:
        with tempfile.TemporaryDirectory() as temporary_directory:
            report_path = Path(temporary_directory) / "load.json"
            arguments = [
                "stress_test.py",
                "http://user:url-secret@127.0.0.1:8000/api/v1/daily-balances?from=2026-12-01&access_token=query-secret",
                "--rates",
                "1",
                "--duration",
                "1",
                "--output",
                str(report_path),
            ]
            output = io.StringIO()
            with patch.object(stress_test, "send_request", return_value=(200, 0.012)), \
                    patch("sys.argv", arguments), \
                    patch.dict(os.environ, {"STRESS_TEST_BEARER_TOKEN": "secret-test-token"}), \
                    contextlib.redirect_stdout(output):
                self.assertEqual(stress_test.main(), 0)

            report_text = report_path.read_text(encoding="utf-8")
            report = json.loads(report_text)
            self.assertNotIn("secret-test-token", report_text)
            self.assertNotIn("url-secret", report_text)
            self.assertNotIn("query-secret", report_text)
            self.assertIn("access_token=%5BREDACTED%5D", report["endpoint"])
            self.assertEqual(report["result"], "PASS")
            self.assertTrue(report["authentication_configured"])
            self.assertFalse(report["token_refresh_configured"])
            self.assertEqual(report["stages"][0]["status_counts"], {"200": 1})
            self.assertEqual(report["stages"][0]["latency_ms"]["p95"], 12.0)
            self.assertIn("Bearer token configured", output.getvalue())

    def test_rejects_non_loopback_destinations(self) -> None:
        with self.assertRaises(ValueError):
            stress_test.validate_loopback_url("http://192.0.2.10:8000/health")


if __name__ == "__main__":
    unittest.main()
