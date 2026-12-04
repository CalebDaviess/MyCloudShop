from datetime import datetime, timedelta, timezone
import hashlib
import json
import logging
import math
from typing import Any

import azure.functions as func

app = func.FunctionApp()

LOW_STOCK_THRESHOLD = 3
UK_VAT_RATE = 0.20
FREE_NEXT_DAY_THRESHOLD = 100.0


def is_nonnegative_number(value: object) -> bool:
    if isinstance(value, bool):
        return False
    if isinstance(value, int):
        return value >= 0
    return isinstance(value, float) and math.isfinite(value) and value >= 0


def next_business_day(moment: datetime) -> str:
    candidate = moment.date() + timedelta(days=1)
    while candidate.weekday() >= 5:  # Saturday (5) or Sunday (6)
        candidate += timedelta(days=1)
    return candidate.isoformat()


def build_receipt_number(order_id: int, event_id: str) -> str:
    digest = hashlib.sha256(event_id.encode("utf-8")).hexdigest()[:6].upper()
    return f"RCP-CC-{order_id:06d}-{digest}"


def build_health_payload() -> dict[str, Any]:
    return {
        "status": "ok",
        "service": "CloudCartOrderProcessor",
        "version": "2.0",
        "timestamp": datetime.now(timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ"),
    }


def process_order_event(
    order: object, now: datetime | None = None
) -> tuple[int, dict[str, Any]]:
    if not isinstance(order, dict):
        return 400, {"error": "Request body must be a JSON object."}

    order_id = order.get("order_id")
    event_id = order.get("event_id")
    status = order.get("status")
    total = order.get("total")
    delivery_fee_raw = order.get("delivery_fee")
    items = order.get("items")

    if (
        isinstance(order_id, bool)
        or not isinstance(order_id, int)
        or order_id < 1
        or not isinstance(event_id, str)
        or event_id != f"cloudcart-order-{order_id}"
        or not isinstance(status, str)
        or not status.strip()
        or not is_nonnegative_number(total)
        or (delivery_fee_raw is not None and not is_nonnegative_number(delivery_fee_raw))
        or order.get("currency") != "GBP"
        or not isinstance(items, list)
        or not items
    ):
        return 400, {"error": "Order details are invalid."}

    receipt_lines: list[dict[str, Any]] = []
    low_stock_alerts: list[dict[str, Any]] = []
    subtotal_raw = 0.0
    item_count = 0

    for item in items:
        if not isinstance(item, dict):
            return 400, {"error": "Order item details are invalid."}

        name = item.get("name")
        quantity = item.get("quantity")
        unit_price = item.get("unit_price")
        remaining_stock = item.get("remaining_stock")

        if (
            not isinstance(name, str)
            or not name.strip()
            or len(name) > 120
            or isinstance(quantity, bool)
            or not isinstance(quantity, int)
            or quantity < 1
            or not is_nonnegative_number(unit_price)
            or (
                remaining_stock is not None
                and (
                    isinstance(remaining_stock, bool)
                    or not isinstance(remaining_stock, int)
                    or remaining_stock < 0
                )
            )
        ):
            return 400, {"error": "Order item details are invalid."}

        clean_name = name.strip()
        unit_price_rounded = round(float(unit_price), 2)
        line_total = round(quantity * unit_price_rounded, 2)
        subtotal_raw += line_total
        item_count += quantity

        receipt_lines.append(
            {
                "name": clean_name,
                "quantity": quantity,
                "unit_price": unit_price_rounded,
                "line_total": line_total,
            }
        )

        if remaining_stock is not None and remaining_stock <= LOW_STOCK_THRESHOLD:
            low_stock_alerts.append(
                {
                    "name": clean_name,
                    "remaining_stock": remaining_stock,
                    "severity": "out_of_stock" if remaining_stock == 0 else "low_stock",
                }
            )

    subtotal = round(subtotal_raw, 2)
    total_rounded = round(float(total), 2)
    delivery_fee = (
        round(float(delivery_fee_raw), 2)
        if delivery_fee_raw is not None
        else round(max(0.0, total_rounded - subtotal), 2)
    )
    vat_included = round(total_rounded - (total_rounded / (1.0 + UK_VAT_RATE)), 2)

    moment = now or datetime.now(timezone.utc)
    dispatch_tier = (
        "Free Next-Day UK Dispatch"
        if subtotal >= FREE_NEXT_DAY_THRESHOLD
        else "Standard Tracked UK Dispatch"
    )

    receipt = {
        "receipt_number": build_receipt_number(order_id, event_id),
        "processed_at": moment.strftime("%Y-%m-%dT%H:%M:%SZ"),
        "order_status": status.strip(),
        "item_count": item_count,
        "subtotal": subtotal,
        "delivery_fee": delivery_fee,
        "vat_included": vat_included,
        "total": total_rounded,
        "currency": "GBP",
        "dispatch_tier": dispatch_tier,
        "estimated_dispatch": next_business_day(moment),
        "lines": receipt_lines,
    }

    logging.info(
        "CloudCartNewOrder accepted | event_id=%s | receipt=%s | units=%d | subtotal=GBP%.2f | vat=GBP%.2f | total=GBP%.2f | dispatch=%s (%s)",
        event_id,
        receipt["receipt_number"],
        item_count,
        subtotal,
        vat_included,
        total_rounded,
        dispatch_tier,
        receipt["estimated_dispatch"],
    )
    if low_stock_alerts:
        logging.warning(
            "CloudCart low-stock alert for %s: %s",
            event_id,
            json.dumps(low_stock_alerts),
        )

    return 202, {
        "accepted": True,
        "event_id": event_id,
        "receipt": receipt,
        "low_stock_alerts": low_stock_alerts,
    }


@app.function_name(name="CloudCartHealth")
@app.route(
    route="health",
    methods=["GET"],
    auth_level=func.AuthLevel.ANONYMOUS,
)
def health(req: func.HttpRequest) -> func.HttpResponse:
    payload = build_health_payload()
    logging.info("CloudCartHealth check OK | version=%s | timestamp=%s", payload["version"], payload["timestamp"])
    return func.HttpResponse(
        json.dumps(payload),
        status_code=200,
        mimetype="application/json",
    )


@app.function_name(name="CloudCartNewOrder")
@app.route(
    route="neworder",
    methods=["POST"],
    auth_level=func.AuthLevel.FUNCTION,
)
def new_order(req: func.HttpRequest) -> func.HttpResponse:
    try:
        order = req.get_json()
    except ValueError:
        logging.warning("CloudCartNewOrder rejected invalid JSON request body.")
        return func.HttpResponse(
            json.dumps({"error": "Request body must be valid JSON."}),
            status_code=400,
            mimetype="application/json",
        )

    status_code, payload = process_order_event(order)
    if status_code >= 400:
        logging.warning("CloudCartNewOrder validation failed (%d): %s", status_code, payload.get("error", "unknown"))
    return func.HttpResponse(
        json.dumps(payload),
        status_code=status_code,
        mimetype="application/json",
    )
