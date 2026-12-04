from datetime import datetime, timezone
import importlib.util
import json
from pathlib import Path
import sys
import types
import unittest


def _load_function_module():
    if "azure.functions" not in sys.modules:
        azure_pkg = types.ModuleType("azure")
        func_mod = types.ModuleType("azure.functions")

        class _AuthLevel:
            ANONYMOUS = "anonymous"
            FUNCTION = "function"

        class _HttpResponse:
            def __init__(self, body, status_code=200, mimetype="application/json"):
                self._body = body.encode("utf-8") if isinstance(body, str) else body
                self.status_code = status_code
                self.mimetype = mimetype

            def get_body(self):
                return self._body

        class _HttpRequest:
            def __init__(self, body=b""):
                self._body = body

            def get_json(self):
                return json.loads(self._body.decode("utf-8"))

        class _FunctionApp:
            def function_name(self, name):
                return lambda fn: fn

            def route(self, route, methods, auth_level):
                return lambda fn: fn

        func_mod.AuthLevel = _AuthLevel
        func_mod.HttpResponse = _HttpResponse
        func_mod.HttpRequest = _HttpRequest
        func_mod.FunctionApp = _FunctionApp
        azure_pkg.functions = func_mod
        sys.modules["azure"] = azure_pkg
        sys.modules["azure.functions"] = func_mod

    module_path = Path(__file__).resolve().parent.parent / "function_app.py"
    spec = importlib.util.spec_from_file_location("cloudcart_function_app", module_path)
    module = importlib.util.module_from_spec(spec)
    assert spec.loader is not None
    spec.loader.exec_module(module)
    return module


function_app = _load_function_module()


class CloudCartFunctionTests(unittest.TestCase):
    def test_valid_order_generates_receipt_and_next_day_dispatch(self):
        fixed_now = datetime(2026, 12, 4, 14, 30, 0, tzinfo=timezone.utc)  # Friday
        status_code, body = function_app.process_order_event(
            {
                "event_id": "cloudcart-order-42",
                "order_id": 42,
                "status": "Order received",
                "total": 149.98,
                "delivery_fee": 0,
                "currency": "GBP",
                "items": [
                    {
                        "name": "Wireless ANC Headphones",
                        "quantity": 2,
                        "unit_price": 74.99,
                        "remaining_stock": 2,
                    }
                ],
            },
            now=fixed_now,
        )

        self.assertEqual(status_code, 202)
        self.assertTrue(body["accepted"])
        self.assertEqual(body["event_id"], "cloudcart-order-42")
        receipt = body["receipt"]
        self.assertTrue(receipt["receipt_number"].startswith("RCP-CC-000042-"))
        self.assertEqual(receipt["item_count"], 2)
        self.assertEqual(receipt["subtotal"], 149.98)
        self.assertEqual(receipt["delivery_fee"], 0.0)
        self.assertEqual(receipt["vat_included"], 25.0)
        self.assertEqual(receipt["total"], 149.98)
        self.assertEqual(receipt["dispatch_tier"], "Free Next-Day UK Dispatch")
        self.assertEqual(receipt["estimated_dispatch"], "2026-12-07")  # Monday
        self.assertEqual(len(body["low_stock_alerts"]), 1)
        self.assertEqual(body["low_stock_alerts"][0]["severity"], "low_stock")

    def test_standard_delivery_and_minimal_payload_backwards_compatible(self):
        fixed_now = datetime(2026, 12, 1, 10, 0, 0, tzinfo=timezone.utc)  # Tuesday
        status_code, body = function_app.process_order_event(
            {
                "event_id": "cloudcart-order-7",
                "order_id": 7,
                "status": "Order received",
                "total": 54.95,
                "currency": "GBP",
                "items": [{"name": "USB-C Hub", "quantity": 1, "unit_price": 50.0}],
            },
            now=fixed_now,
        )

        self.assertEqual(status_code, 202)
        receipt = body["receipt"]
        self.assertEqual(receipt["delivery_fee"], 4.95)
        self.assertEqual(receipt["dispatch_tier"], "Standard Tracked UK Dispatch")
        self.assertEqual(receipt["estimated_dispatch"], "2026-12-02")
        self.assertEqual(body["low_stock_alerts"], [])

    def test_rejects_mismatched_event_id_and_invalid_items(self):
        status_code, body = function_app.process_order_event(
            {
                "event_id": "cloudcart-order-99",
                "order_id": 1,
                "status": "Order received",
                "total": 10,
                "currency": "GBP",
                "items": [{"name": "Cable", "quantity": 1, "unit_price": 10}],
            }
        )
        self.assertEqual(status_code, 400)
        self.assertIn("error", body)

        status_code_2, _ = function_app.process_order_event(
            {
                "event_id": "cloudcart-order-1",
                "order_id": 1,
                "status": "Order received",
                "total": 10,
                "currency": "GBP",
                "items": [
                    {
                        "name": "Cable",
                        "quantity": 1,
                        "unit_price": 10,
                        "remaining_stock": -1,
                    }
                ],
            }
        )
        self.assertEqual(status_code_2, 400)

    def test_health_endpoint_payload(self):
        payload = function_app.build_health_payload()
        self.assertEqual(payload["status"], "ok")
        self.assertEqual(payload["service"], "CloudCartOrderProcessor")


if __name__ == "__main__":
    unittest.main()
