#!/usr/bin/env python3
"""Run a controlled, loopback-only HTTP load test without third-party packages."""

from __future__ import annotations

import argparse
import json
import ipaddress
import os
import threading
import time
import urllib.error
import urllib.request
from concurrent.futures import Future, ThreadPoolExecutor
from datetime import datetime, timezone
from pathlib import Path
from urllib.parse import parse_qsl, urlencode, urlparse, urlsplit, urlunsplit


def validate_loopback_url(url: str) -> None:
    host = urlparse(url).hostname
    if host is None or host.lower() == "localhost":
        return
    try:
        if not ipaddress.ip_address(host).is_loopback:
            raise ValueError("Only localhost/loopback endpoints are allowed.")
    except ValueError as error:
        raise ValueError("Only localhost/loopback endpoints are allowed.") from error


def redact_url(url: str) -> str:
    parts = urlsplit(url)
    sensitive_names = {"access_token", "api_key", "auth", "authorization", "client_secret", "id_token", "password", "secret", "token"}
    query = [
        (key, "[REDACTED]" if key.lower() in sensitive_names else value)
        for key, value in parse_qsl(parts.query, keep_blank_values=True)
    ]
    host = parts.hostname or ""
    if ":" in host and not host.startswith("["):
        host = f"[{host}]"
    netloc = f"{host}:{parts.port}" if parts.port is not None else host
    return urlunsplit((parts.scheme, netloc, parts.path, urlencode(query), ""))


def send_request(url: str, timeout: float, bearer_token: str | None) -> tuple[int | None, float]:
    started_at = time.perf_counter()
    headers = {"User-Agent": "fluxo-caixa-local-stress-test/1.0"}
    if bearer_token:
        headers["Authorization"] = f"Bearer {bearer_token}"
    request = urllib.request.Request(url, headers=headers)
    try:
        with urllib.request.urlopen(request, timeout=timeout) as response:
            status = response.status
    except urllib.error.HTTPError as error:
        status = error.code
        error.close()
    except (urllib.error.URLError, TimeoutError, OSError):
        status = None
    return status, time.perf_counter() - started_at


class RefreshingBearerToken:
    """Refresh an OIDC access token before expiry without exposing credentials."""

    def __init__(self, token_url: str, client_id: str, refresh_token: str) -> None:
        self.token_url = token_url
        self.client_id = client_id
        self.refresh_token = refresh_token
        self.access_token: str | None = None
        self.expires_at = 0.0
        self.lock = threading.Lock()

    def get_access_token(self) -> str:
        with self.lock:
            if self.access_token and time.monotonic() < self.expires_at - 30:
                return self.access_token

            body = urlencode({
                "grant_type": "refresh_token",
                "client_id": self.client_id,
                "refresh_token": self.refresh_token,
            }).encode("utf-8")
            request = urllib.request.Request(
                self.token_url,
                data=body,
                headers={"Content-Type": "application/x-www-form-urlencoded"},
                method="POST",
            )
            with urllib.request.urlopen(request, timeout=5) as response:
                token_response = json.loads(response.read())

            access_token = token_response.get("access_token")
            if not access_token:
                raise ValueError("OIDC refresh response did not include an access token.")
            self.access_token = access_token
            self.refresh_token = token_response.get("refresh_token", self.refresh_token)
            self.expires_at = time.monotonic() + float(token_response.get("expires_in", 300))
            return self.access_token


def percentile(values: list[float], percentile_value: float) -> float:
    if not values:
        return 0.0
    ordered = sorted(values)
    index = round((len(ordered) - 1) * percentile_value)
    return ordered[index]


def run_stage(
    url: str,
    requests_per_second: int,
    duration: int,
    timeout: float,
    bearer_token: str | None,
    refreshing_token: RefreshingBearerToken | None = None,
) -> dict[str, object]:
    planned_requests = requests_per_second * duration
    results: list[tuple[int | None, float]] = []
    results_lock = threading.Lock()
    started_at = time.perf_counter()

    def record_result() -> None:
        started_at = time.perf_counter()
        try:
            current_token = refreshing_token.get_access_token() if refreshing_token else bearer_token
            result = send_request(url, timeout, current_token)
        except Exception:
            result = (None, time.perf_counter() - started_at)
        with results_lock:
            results.append(result)

    futures: list[Future[None]] = []
    with ThreadPoolExecutor(max_workers=max(8, requests_per_second * 2)) as executor:
        for request_number in range(planned_requests):
            due_at = started_at + request_number / requests_per_second
            delay = due_at - time.perf_counter()
            if delay > 0:
                time.sleep(delay)
            futures.append(executor.submit(record_result))
        for future in futures:
            future.result()

    elapsed = time.perf_counter() - started_at
    latencies = [latency for _, latency in results]
    failures = sum(status is None or not 200 <= status < 300 for status, _ in results)
    error_rate = failures / len(results) if results else 1.0
    service_failures = sum(status is None or status >= 500 for status, _ in results)
    service_error_rate = service_failures / len(results) if results else 1.0
    successful_responses = sum(status is not None and 200 <= status < 300 for status, _ in results)
    status_counts: dict[str, int] = {}
    for status, _ in results:
        label = str(status) if status is not None else "network-error"
        status_counts[label] = status_counts.get(label, 0) + 1

    stage = {
        "offered_requests_per_second": requests_per_second,
        "duration_seconds": duration,
        "planned_requests": planned_requests,
        "completed_requests": len(results),
        "elapsed_seconds": round(elapsed, 3),
        "completed_requests_per_second": round(len(results) / elapsed, 3) if elapsed else 0.0,
        "failed_requests": failures,
        "error_rate": round(error_rate, 6),
        "service_failures": service_failures,
        "service_error_rate": round(service_error_rate, 6),
        "successful_2xx_responses": successful_responses,
        "status_counts": status_counts,
        "latency_ms": {
            "p50": round(percentile(latencies, 0.50) * 1000, 3),
            "p95": round(percentile(latencies, 0.95) * 1000, 3),
            "p99": round(percentile(latencies, 0.99) * 1000, 3),
        },
        "passed_error_rate_limit": error_rate <= 0.05,
    }
    print(
        f"{requests_per_second:>2} req/s x {duration:>2}s | "
        f"completed={len(results):>4}/{planned_requests:<4} "
        f"completed_rate={stage['completed_requests_per_second']:>6.1f}/s "
        f"errors={failures:>3} ({error_rate:.1%}) "
        f"p50={stage['latency_ms']['p50']:>7.1f}ms "
        f"p95={stage['latency_ms']['p95']:>7.1f}ms "
        f"p99={stage['latency_ms']['p99']:>7.1f}ms "
        f"statuses={status_counts}"
    )
    return stage


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("url", help="HTTP endpoint on localhost/loopback only")
    parser.add_argument("--rates", default="10,25,50", help="Comma-separated request rates; default: 10,25,50")
    parser.add_argument("--duration", type=int, default=10, help="Seconds per rate; default: 10")
    parser.add_argument(
        "--profile",
        choices=("custom", "nfr-perf-01"),
        default="custom",
        help="nfr-perf-01 runs 50 req/s for 30 minutes and checks project SLOs.",
    )
    parser.add_argument("--timeout", type=float, default=5.0, help="Request timeout in seconds; default: 5")
    parser.add_argument(
        "--token-env",
        default="STRESS_TEST_BEARER_TOKEN",
        help="Environment variable containing an optional OIDC access token; token is never printed.",
    )
    parser.add_argument(
        "--output",
        type=Path,
        help="Optional path for a JSON report; bearer tokens are never included.",
    )
    args = parser.parse_args()

    validate_loopback_url(args.url)
    if args.profile == "nfr-perf-01":
        args.rates, args.duration = "50", 1800
    rates = [int(rate) for rate in args.rates.split(",")]
    if not rates or any(rate < 1 or rate > 50 for rate in rates):
        parser.error("Rates must be between 1 and 50 requests per second.")
    if args.duration < 1 or args.duration > 1800:
        parser.error("Duration must be between 1 and 1800 seconds per rate.")

    print(f"Endpoint: {redact_url(args.url)}")
    print(f"Profile: {', '.join(map(str, rates))} req/s; {args.duration}s per stage; max 50 req/s")
    bearer_token = os.environ.get(args.token_env)
    refresh_token = os.environ.get("STRESS_TEST_REFRESH_TOKEN")
    refreshing_token = None
    if refresh_token:
        token_url = os.environ.get(
            "STRESS_TEST_TOKEN_URL",
            "http://127.0.0.1:8180/realms/fluxo-dev/protocol/openid-connect/token",
        )
        client_id = os.environ.get("STRESS_TEST_CLIENT_ID", "fluxo-caixa-web-dev")
        refreshing_token = RefreshingBearerToken(token_url, client_id, refresh_token)
    authentication_configured = bool(bearer_token or refreshing_token)
    if refreshing_token:
        print("Authentication: Bearer token refresh configured")
    else:
        print(f"Authentication: {'Bearer token configured' if bearer_token else 'none'}")
    if args.profile == "nfr-perf-01":
        print("Expected: 50 req/s x 1800s; service errors <= 1%; p95 <= 500ms; p99 <= 1000ms; responses 2xx.")
    else:
        print("Pass criterion: HTTP 2xx error rate <= 5% (latency target not specified).")
    stages = []
    for rate in rates:
        stage = run_stage(args.url, rate, args.duration, args.timeout, bearer_token, refreshing_token)
        stages.append(stage)
        if not stage["passed_error_rate_limit"]:
            break
    if args.profile == "nfr-perf-01":
        for stage in stages:
            stage["passed_service_error_slo"] = stage["service_error_rate"] <= 0.01
            stage["passed_p95_slo"] = stage["latency_ms"]["p95"] <= 500
            stage["passed_p99_slo"] = stage["latency_ms"]["p99"] <= 1000
            stage["passed_2xx_check"] = stage["successful_2xx_responses"] == stage["completed_requests"]
        passed = len(stages) == 1 and all(
            stage["passed_service_error_slo"]
            and stage["passed_p95_slo"]
            and stage["passed_p99_slo"]
            and stage["passed_2xx_check"]
            and stage["completed_requests"] == stage["planned_requests"]
            for stage in stages
        )
    else:
        passed = len(stages) == len(rates) and all(stage["passed_error_rate_limit"] for stage in stages)
    if args.output:
        report = {
            "generated_at": datetime.now(timezone.utc).isoformat(),
            "endpoint": redact_url(args.url),
            "authentication_configured": authentication_configured,
            "token_refresh_configured": bool(refreshing_token),
            "timeout_seconds": args.timeout,
            "error_rate_limit": 0.05,
            "profile": args.profile,
            "expected_criteria": {
                "offered_requests_per_second": 50,
                "duration_seconds": 1800,
                "service_error_rate_max": 0.01,
                "latency_p95_ms_max": 500,
                "latency_p99_ms_max": 1000,
                "http_status_required": "2xx",
            } if args.profile == "nfr-perf-01" else {"http_2xx_error_rate_max": 0.05},
            "result": "PASS" if passed else "FAIL",
            "stages": stages,
        }
        args.output.parent.mkdir(parents=True, exist_ok=True)
        args.output.write_text(json.dumps(report, indent=2, sort_keys=True) + "\n", encoding="utf-8")
        print(f"JSON report: {args.output}")
    print(f"Result: {'PASS' if passed else 'FAIL'}")
    return 0 if passed else 1


if __name__ == "__main__":
    raise SystemExit(main())
