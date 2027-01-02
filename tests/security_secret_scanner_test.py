import importlib.util
import unittest
from pathlib import Path

path = Path(__file__).resolve().parents[1] / "scripts/security/scan_secrets.py"
spec = importlib.util.spec_from_file_location("secret_scan", path)
scanner = importlib.util.module_from_spec(spec)
spec.loader.exec_module(scanner)


class SecretScannerTests(unittest.TestCase):
    def test_provider_and_header_values(self):
        provider = b"sk_" + b"test_" + b"a" * 40
        header = b"Basic " + b"A" * 48
        self.assertTrue(scanner.detect(provider))
        self.assertTrue(scanner.detect(header))

    def test_literal_assignment(self):
        value = b"production-" + b"a" * 24
        self.assertTrue(scanner.detect(b"$api_key = '" + value + b"';"))

    def test_placeholders_and_references(self):
        for source in [b"'api_key'=>'API key'", b"'api_key'=>'ARKESEL_API_KEY'",
                       b"'api-key: ' . $config['api_key']", b"$api_key='your-provider-key';"]:
            self.assertEqual(scanner.detect(source), [])

    def test_no_matched_values_in_findings(self):
        value = b"sk_" + b"test_" + b"b" * 40
        self.assertNotIn(value.decode(), str(scanner.detect(value)))


if __name__ == "__main__":
    unittest.main()
