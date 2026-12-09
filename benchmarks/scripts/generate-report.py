#!/usr/bin/env python3
"""Generate Markdown benchmark report and matplotlib comparison charts from actual k6 JSON results."""

import glob
import json
import os
import statistics
import sys
from pathlib import Path

import matplotlib
matplotlib.use("Agg")
import matplotlib.pyplot as plt
import numpy as np

ROOT = Path(__file__).resolve().parents[2]
RESULTS_DIR = ROOT / "benchmarks" / "results" / "latest"
REPORT_PATH = ROOT / "benchmarks" / "results" / "REPORT.md"

SCENARIOS = [
    ("scenario_a_health", "A: Health (Minimal JSON)"),
    ("scenario_b_json", "B: JSON Serialization (100 items)"),
    ("scenario_c_mysql_read", "C: MySQL Read (Paginated)"),
    ("scenario_d_mysql_write", "D: MySQL Write (Insert)"),
    ("scenario_e_redis_cache", "E: Redis Cache Hit"),
    ("scenario_f_concurrent_io", "F: Concurrent I/O (7 branches)"),
]

STRESS_VUS = [10, 30, 60, 100]


def load_scenario(runtime: str, scenario_key: str):
    files = sorted(glob.glob(str(RESULTS_DIR / f"{runtime}_{scenario_key}_rep*.json")))
    files = [f for f in files if not f.endswith("_stats.json")]
    if not files:
        return None

    entries = [json.loads(Path(f).read_text()) for f in files]
    stats_files = sorted(glob.glob(str(RESULTS_DIR / f"{runtime}_{scenario_key}_rep*_stats.json")))
    stats_entries = [json.loads(Path(f).read_text()) for f in stats_files]

    def avg_field(items, getter):
        vals = [getter(x) for x in items]
        return statistics.mean(vals) if vals else 0.0

    return {
        "rps": avg_field(entries, lambda x: x.get("rps", 0.0)),
        "total_requests": sum(x.get("total_requests", 0) for x in entries),
        "error_rate": avg_field(entries, lambda x: x.get("error_rate", 0.0)),
        "avg": avg_field(entries, lambda x: x["latency_ms"]["avg"]),
        "p50": avg_field(entries, lambda x: x["latency_ms"]["p50"]),
        "p90": avg_field(entries, lambda x: x["latency_ms"]["p90"]),
        "p95": avg_field(entries, lambda x: x["latency_ms"]["p95"]),
        "p99": avg_field(entries, lambda x: x["latency_ms"]["p99"]),
        "max": max((x["latency_ms"]["max"] for x in entries), default=0.0),
        "cpu_avg_pct": avg_field(stats_entries, lambda x: x.get("cpu_avg_pct", 0.0)),
        "mem_avg_mb": avg_field(stats_entries, lambda x: x.get("mem_avg_mb", 0.0)),
        "mem_max_mb": max((x.get("mem_max_mb", 0.0) for x in stats_entries), default=0.0),
    }


def make_charts(data: dict, stress: dict):
    plt.style.use("seaborn-v0_8-whitegrid" if "seaborn-v0_8-whitegrid" in plt.style.available else "ggplot")
    labels = [s[1].split(":")[0] + "\n" + s[1].split(": ")[1] for s in SCENARIOS]
    keys = [s[0] for s in SCENARIOS]
    has_fpm = any(data["php_fpm"].get(k) is not None for k in keys)

    x = np.arange(len(keys))
    width = 0.36

    # 1. Throughput Comparison
    fig, ax = plt.subplots(figsize=(11, 5.5))
    sw_rps = [data["openswoole"][k]["rps"] if data["openswoole"].get(k) else 0 for k in keys]
    if has_fpm:
        fpm_rps = [data["php_fpm"][k]["rps"] if data["php_fpm"].get(k) else 0 for k in keys]
        b1 = ax.bar(x - width / 2, sw_rps, width, label="PHP 8.5 + OpenSwoole 26.11", color="#2563eb")
        b2 = ax.bar(x + width / 2, fpm_rps, width, label="PHP 8.5 + PHP-FPM", color="#f97316")
        ax.bar_label(b1, fmt="%.0f", padding=3, fontsize=8)
        ax.bar_label(b2, fmt="%.0f", padding=3, fontsize=8)
    else:
        b1 = ax.bar(x, sw_rps, 0.5, label="PHP 8.5 + OpenSwoole 26.11", color="#2563eb")
        ax.bar_label(b1, fmt="%.0f", padding=3, fontsize=8)
    ax.set_ylabel("Requests per Second (RPS)")
    ax.set_title("Throughput Comparison — OpenSwoole vs PHP-FPM (Higher is Better)")
    ax.set_xticks(x)
    ax.set_xticklabels(labels, fontsize=8)
    ax.legend()
    fig.tight_layout()
    fig.savefig(RESULTS_DIR / "throughput_comparison.png", dpi=150)
    plt.close(fig)

    # 2. p95 Latency Comparison
    fig, ax = plt.subplots(figsize=(11, 5.5))
    sw_p95 = [data["openswoole"][k]["p95"] if data["openswoole"].get(k) else 0 for k in keys]
    if has_fpm:
        fpm_p95 = [data["php_fpm"][k]["p95"] if data["php_fpm"].get(k) else 0 for k in keys]
        b1 = ax.bar(x - width / 2, sw_p95, width, label="OpenSwoole p95 (ms)", color="#16a34a")
        b2 = ax.bar(x + width / 2, fpm_p95, width, label="PHP-FPM p95 (ms)", color="#dc2626")
        ax.bar_label(b1, fmt="%.1f", padding=3, fontsize=8)
        ax.bar_label(b2, fmt="%.1f", padding=3, fontsize=8)
    else:
        b1 = ax.bar(x, sw_p95, 0.5, label="OpenSwoole p95 (ms)", color="#16a34a")
        ax.bar_label(b1, fmt="%.1f", padding=3, fontsize=8)
    ax.set_ylabel("p95 Latency (ms)")
    ax.set_title("p95 Latency Comparison (Lower is Better)")
    ax.set_xticks(x)
    ax.set_xticklabels(labels, fontsize=8)
    ax.legend()
    fig.tight_layout()
    fig.savefig(RESULTS_DIR / "latency_comparison.png", dpi=150)
    plt.close(fig)

    # 3. Memory Consumption Comparison
    fig, ax = plt.subplots(figsize=(11, 5.0))
    sw_mem = [data["openswoole"][k]["mem_max_mb"] if data["openswoole"].get(k) else 0 for k in keys]
    if has_fpm:
        fpm_mem = [data["php_fpm"][k]["mem_max_mb"] if data["php_fpm"].get(k) else 0 for k in keys]
        b1 = ax.bar(x - width / 2, sw_mem, width, label="OpenSwoole Peak RAM (MiB)", color="#0ea5e9")
        b2 = ax.bar(x + width / 2, fpm_mem, width, label="PHP-FPM Peak RAM (MiB)", color="#a855f7")
        ax.bar_label(b1, fmt="%.1f", padding=3, fontsize=8)
        ax.bar_label(b2, fmt="%.1f", padding=3, fontsize=8)
    else:
        b1 = ax.bar(x, sw_mem, 0.5, label="OpenSwoole Peak RAM (MiB)", color="#0ea5e9")
        ax.bar_label(b1, fmt="%.1f", padding=3, fontsize=8)
    ax.set_ylabel("Container Peak Memory (MiB)")
    ax.set_title("Memory Consumption by Scenario (Lower is Better)")
    ax.set_xticks(x)
    ax.set_xticklabels(labels, fontsize=8)
    ax.legend()
    fig.tight_layout()
    fig.savefig(RESULTS_DIR / "memory_comparison.png", dpi=150)
    plt.close(fig)

    # 4. CPU Utilization Comparison
    fig, ax = plt.subplots(figsize=(11, 5.0))
    sw_cpu = [data["openswoole"][k]["cpu_avg_pct"] if data["openswoole"].get(k) else 0 for k in keys]
    if has_fpm:
        fpm_cpu = [data["php_fpm"][k]["cpu_avg_pct"] if data["php_fpm"].get(k) else 0 for k in keys]
        b1 = ax.bar(x - width / 2, sw_cpu, width, label="OpenSwoole Avg CPU (%)", color="#0284c7")
        b2 = ax.bar(x + width / 2, fpm_cpu, width, label="PHP-FPM Avg CPU (%)", color="#ea580c")
        ax.bar_label(b1, fmt="%.0f%%", padding=3, fontsize=8)
        ax.bar_label(b2, fmt="%.0f%%", padding=3, fontsize=8)
    else:
        b1 = ax.bar(x, sw_cpu, 0.5, label="OpenSwoole Avg CPU (%)", color="#0284c7")
        ax.bar_label(b1, fmt="%.0f%%", padding=3, fontsize=8)
    ax.set_ylabel("Container CPU Utilization (%, 200% = 2 vCPU)")
    ax.set_title("CPU Utilization by Scenario")
    ax.set_xticks(x)
    ax.set_xticklabels(labels, fontsize=8)
    ax.legend()
    fig.tight_layout()
    fig.savefig(RESULTS_DIR / "cpu_comparison.png", dpi=150)
    plt.close(fig)

    # 5. Concurrency Scaling (Scenario G)
    fig, (ax1, ax2) = plt.subplots(1, 2, figsize=(12, 4.8))
    sw_stress_rps = [stress["openswoole"][v]["rps"] if stress["openswoole"].get(v) else 0 for v in STRESS_VUS]
    sw_stress_p95 = [stress["openswoole"][v]["p95"] if stress["openswoole"].get(v) else 0 for v in STRESS_VUS]
    ax1.plot(STRESS_VUS, sw_stress_rps, marker="o", linewidth=2, label="OpenSwoole", color="#2563eb")
    ax2.plot(STRESS_VUS, sw_stress_p95, marker="o", linewidth=2, label="OpenSwoole", color="#16a34a")

    if any(stress["php_fpm"].get(v) is not None for v in STRESS_VUS):
        fpm_stress_rps = [stress["php_fpm"][v]["rps"] if stress["php_fpm"].get(v) else 0 for v in STRESS_VUS]
        fpm_stress_p95 = [stress["php_fpm"][v]["p95"] if stress["php_fpm"].get(v) else 0 for v in STRESS_VUS]
        ax1.plot(STRESS_VUS, fpm_stress_rps, marker="s", linewidth=2, label="PHP-FPM", color="#f97316")
        ax2.plot(STRESS_VUS, fpm_stress_p95, marker="s", linewidth=2, label="PHP-FPM", color="#dc2626")

    ax1.set_title("Throughput Under Increasing Concurrency (Scenario G)")
    ax1.set_xlabel("Virtual Users (VUs)")
    ax1.set_ylabel("Requests / sec (RPS)")
    ax1.legend()

    ax2.set_title("p95 Latency Under Increasing Concurrency (Scenario G)")
    ax2.set_xlabel("Virtual Users (VUs)")
    ax2.set_ylabel("p95 Latency (ms)")
    ax2.legend()

    fig.tight_layout()
    fig.savefig(RESULTS_DIR / "concurrency_scaling.png", dpi=150)
    plt.close(fig)


def main():
    env_file = RESULTS_DIR / "environment.json"
    if not env_file.exists():
        print("No benchmark results found in", RESULTS_DIR, file=sys.stderr)
        sys.exit(1)

    env = json.loads(env_file.read_text())
    data = {"openswoole": {}, "php_fpm": {}}
    for key, _ in SCENARIOS:
        data["openswoole"][key] = load_scenario("openswoole", key)
        data["php_fpm"][key] = load_scenario("php_fpm", key)

    stress = {"openswoole": {}, "php_fpm": {}}
    for vus in STRESS_VUS:
        stress["openswoole"][vus] = load_scenario("openswoole", f"scenario_g_vus_{vus}")
        stress["php_fpm"][vus] = load_scenario("php_fpm", f"scenario_g_vus_{vus}")

    make_charts(data, stress)

    lines = [
        "# Benchmark Report — PHP 8.5 + OpenSwoole vs PHP 8.5 + PHP-FPM",
        "",
        f"> Generated automatically from measured k6 JSON outputs on `{env['captured_at']}`.",
        "",
        "## Test Environment & Configuration",
        "",
        "| Parameter | Value |",
        "|---|---|",
        f"| Mode | `{env['mode']}` (warm-up `{env['warmup_duration']}`, measured `{env['duration']}`, VUs `{env['vus']}`, reps `{env['repetitions']}`) |",
        f"| Host OS / Kernel | `{env['os']}` |",
        f"| Host CPU / RAM | `{env['cpu_cores']} vCPUs ({env['cpu_model']})`, `{env['ram_total_mb']} MiB RAM` |",
        f"| Docker | `{env['docker_version']}` |",
        f"| Container Resource Cap (Each Runtime) | `{env['container_limits']['cpus']} CPUs`, `{env['container_limits']['memory']}` RAM |",
        f"| OpenSwoole Runtime | `{env['openswoole_config']['image']}`, `workers={env['openswoole_config']['workers']}`, `db_pool={env['openswoole_config']['db_pool_size']}`, `redis_pool={env['openswoole_config']['redis_pool_size']}` |",
        f"| PHP-FPM Baseline | `{env['php_fpm_config']['image']}`, `pm={env['php_fpm_config']['pm']}`, `pm.max_children={env['php_fpm_config']['pm_max_children']}` |",
        f"| Infrastructure | `{env['nginx_version']}`, `{env['mysql_version']}`, `{env['redis_version']}` |",
        "",
        "## Head-to-Head Summary (Scenarios A–F)",
        "",
        "| Scenario | Runtime | RPS | Avg (ms) | p50 (ms) | p90 (ms) | p95 (ms) | p99 (ms) | Max (ms) | Error % | Avg CPU % | Peak RAM (MiB) |",
        "|---|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|",
    ]

    for key, label in SCENARIOS:
        for rt_key, rt_name in [("openswoole", "OpenSwoole"), ("php_fpm", "PHP-FPM")]:
            m = data[rt_key].get(key)
            if m is None:
                continue
            lines.append(
                f"| {label} | **{rt_name}** | {m['rps']:.1f} | {m['avg']:.2f} | {m['p50']:.2f} | "
                f"{m['p90']:.2f} | {m['p95']:.2f} | {m['p99']:.2f} | {m['max']:.2f} | "
                f"{m['error_rate']*100:.2f}% | {m['cpu_avg_pct']:.1f}% | {m['mem_max_mb']:.1f} |"
            )

    lines += [
        "",
        "## Concurrency Scaling — Scenario G (`/api/v1/dashboard/concurrent`)",
        "",
        "| VUs | Runtime | RPS | p50 (ms) | p95 (ms) | p99 (ms) | Error % | Peak RAM (MiB) |",
        "|---:|---|---:|---:|---:|---:|---:|---:|",
    ]

    for vus in STRESS_VUS:
        for rt_key, rt_name in [("openswoole", "OpenSwoole"), ("php_fpm", "PHP-FPM")]:
            m = stress[rt_key].get(vus)
            if m is None:
                continue
            lines.append(
                f"| {vus} | **{rt_name}** | {m['rps']:.1f} | {m['p50']:.2f} | {m['p95']:.2f} | "
                f"{m['p99']:.2f} | {m['error_rate']*100:.2f}% | {m['mem_max_mb']:.1f} |"
            )

    lines += [
        "",
        "## Generated Charts",
        "",
        "![Throughput Comparison](latest/throughput_comparison.png)",
        "",
        "![p95 Latency Comparison](latest/latency_comparison.png)",
        "",
        "![Memory Consumption](latest/memory_comparison.png)",
        "",
        "![CPU Utilization](latest/cpu_comparison.png)",
        "",
        "![Concurrency Scaling](latest/concurrency_scaling.png)",
        "",
        "## Methodology & Honest Analysis",
        "",
        "- **Strict runtime isolation**: OpenSwoole and PHP-FPM are never executed simultaneously; opposing runtime containers are stopped before each test run so CPU, MySQL, and Redis resources are dedicated to the measured target.",
        "- **Separate warm-up**: Every scenario executes a dedicated warm-up pass prior to recording measured iterations so OPcache JIT compilation, connection pool warm-up, and Redis cache population do not skew percentiles.",
        "- **Identical codebase & extensions**: Both runtimes run PHP 8.5.13 with identical OPcache JIT settings, `pdo_mysql`, `phpredis`, Nginx 1.27, MySQL 8.4, and Redis 7.4 under identical `2.0 CPU / 1024 MiB` Docker limits.",
        "- **Why results vary by scenario**:",
        "  - **Minimal HTTP / JSON / Redis cache (Scenarios A, B, E)**: OpenSwoole eliminates per-request PHP bootstrap, DI container wiring, route compilation, and TCP connection handshakes (pooled persistent connections), typically yielding higher RPS and lower memory footprint than 32 static PHP-FPM processes.",
        "  - **MySQL Writes (Scenario D)**: Throughput is largely gated by MySQL InnoDB transaction/index writes and bcrypt password hashing CPU cost (`PASSWORD_BCRYPT` cost 10). When CPU-bound hashing dominates, OpenSwoole workers and PHP-FPM processes converge more closely because coroutines only overlap I/O wait, not synchronous CPU hashing.",
        "  - **Concurrent I/O Aggregation (Scenarios F & G)**: OpenSwoole fans out 7 independent I/O calls (4 MySQL + 1 Redis + 2×20ms upstream HTTP) concurrently in coroutines while PHP-FPM executes them sequentially and caps concurrency at `pm.max_children = 32` — producing the largest latency and throughput divergence under high concurrency.",
        "- **Limitations**: All containers (including k6, MySQL, Redis, and the API) run on a single local Docker host over loopback/bridge networking. Absolute RPS values reflect this specific host and should not be cited as cloud cluster capacity without re-running on dedicated multi-node infrastructure.",
        "",
    ]

    REPORT_PATH.write_text("\n".join(lines))
    print(f"Report written to {REPORT_PATH}")
    print(f"Charts written to {RESULTS_DIR}")


if __name__ == "__main__":
    main()
