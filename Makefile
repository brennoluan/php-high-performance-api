.PHONY: help install dev up down restart logs shell \
	test test-unit test-integration test-functional test-concurrency \
	analyse format format-check migrate seed \
	benchmark benchmark-smoke benchmark-full benchmark-compare benchmark-report \
	metrics grafana clean

COMPOSE := docker compose
BENCH_COMPOSE := docker compose -f docker-compose.yml -f docker-compose.benchmark.yml

help: ## Show available Make targets
	@grep -E '^[a-zA-Z0-9_-]+:.*?## ' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "}; {printf "  \033[36m%-20s\033[0m %s\n", $$1, $$2}'

install: ## Copy .env if missing and build containers
	@test -f .env || cp .env.example .env
	$(COMPOSE) build

dev: install up migrate seed ## Initialize, start full stack, migrate and seed database

up: ## Start the complete Docker Compose stack
	@test -f .env || cp .env.example .env
	$(COMPOSE) up -d --build

down: ## Stop and remove containers
	$(BENCH_COMPOSE) --profile bench-swoole --profile bench-fpm --profile benchmark down --remove-orphans

restart: ## Restart application and Nginx containers
	$(COMPOSE) restart app nginx

logs: ## Follow Docker Compose logs
	$(COMPOSE) logs -f

shell: ## Open an interactive shell inside the PHP 8.5 + OpenSwoole container
	$(COMPOSE) exec app bash

test: ## Run all PHPUnit test suites inside the OpenSwoole container
	$(COMPOSE) exec -T app vendor/bin/phpunit --testdox

test-unit: ## Run Unit test suite
	$(COMPOSE) exec -T app vendor/bin/phpunit --testsuite=Unit --testdox

test-integration: ## Run Integration test suite (MySQL + Redis)
	$(COMPOSE) exec -T app vendor/bin/phpunit --testsuite=Integration --testdox

test-functional: ## Run Functional HTTP test suite
	$(COMPOSE) exec -T app vendor/bin/phpunit --testsuite=Functional --testdox

test-concurrency: ## Run Coroutine Concurrency and Multi-User State Isolation tests
	$(COMPOSE) exec -T app vendor/bin/phpunit --testsuite=Concurrency --testdox

analyse: ## Run PHPStan static analysis at level max
	$(COMPOSE) exec -T app composer analyse

format: ## Auto-format PHP code with PHP-CS-Fixer
	$(COMPOSE) exec -T app composer format

format-check: ## Check PHP code style without modifying files
	$(COMPOSE) exec -T app composer format:check

migrate: ## Run MySQL database migrations
	$(COMPOSE) exec -T app php bin/console.php migrate

seed: ## Seed deterministic sample data into MySQL
	$(COMPOSE) exec -T app php bin/console.php seed

benchmark: benchmark-compare ## Alias for head-to-head benchmark comparison

benchmark-smoke: ## Run quick OpenSwoole smoke benchmark
	./benchmarks/scripts/run-benchmark.sh smoke

benchmark-full: ## Run extended multi-repetition OpenSwoole vs PHP-FPM benchmark
	./benchmarks/scripts/run-benchmark.sh full

benchmark-compare: ## Run isolated OpenSwoole vs PHP-FPM comparison across Scenarios A-G
	./benchmarks/scripts/run-benchmark.sh compare

benchmark-report: ## Regenerate Markdown report and PNG charts from latest JSON results
	python3 benchmarks/scripts/generate-report.py
	php bin/benchmark.php

metrics: ## Print live Prometheus metrics from internal OpenSwoole endpoint
	$(COMPOSE) exec -T app curl -fsS http://127.0.0.1:9501/metrics

grafana: ## Print Grafana and Prometheus URLs
	@echo "Grafana:    http://localhost:$${GRAFANA_PORT:-3000} (admin / see .env)"
	@echo "Prometheus: http://localhost:$${PROMETHEUS_PORT:-9090}"
	@echo "API:        http://localhost:$${API_PORT:-8080}/health"

clean: ## Stop stack, remove volumes and local caches
	$(BENCH_COMPOSE) --profile bench-swoole --profile bench-fpm --profile benchmark down -v --remove-orphans
	rm -rf var/cache/*
