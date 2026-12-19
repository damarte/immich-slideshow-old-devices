.DEFAULT_GOAL := help
SHELL := /bin/bash

DOCKER ?= docker
COMPOSE ?= $(DOCKER) compose
TEST_IMAGE ?= immich-slideshow-test
DOCKER_USER := $$(id -u):$$(id -g)
TEST_RUN = $(DOCKER) run --rm --user "$(DOCKER_USER)" -e HOME=/tmp -e COMPOSER_HOME=/tmp/composer -v "$(CURDIR)":/app -w /app $(TEST_IMAGE)
TEST_IMAGE_STAMP := .test-image.stamp
TEST_IMAGE_HASH = $(shell sha256sum Dockerfile.test | awk '{print $$1}')
DEPS_HASH = $(shell cat composer.json composer.lock | sha256sum | awk '{print $$1}')

.PHONY: help test-image deps start stop restart status logs shell build test test-unit test-integration test-compat lint analyze cs cs-fix audit coverage ci clean

help: ## ❓ Show this help
	@awk 'BEGIN {printf "Usage: make <target>\n\nTargets:\n"} /^[a-zA-Z_-]+:.*## / {target = $$1; sub(/:$$/, "", target); desc = $$0; sub(/^[^#]*## /, "", desc); emoji = desc; sub(/ .*/, "", emoji); sub(/^[^ ]+ /, "", desc); printf "  %s \033[36m%-18s\033[0m %s\n", emoji, target, desc}' $(MAKEFILE_LIST)

test-image: ## 🐳 Build the development/test image
	@if ! $(DOCKER) image inspect $(TEST_IMAGE) >/dev/null 2>&1 || [ "$$(cat $(TEST_IMAGE_STAMP) 2>/dev/null)" != "$(TEST_IMAGE_HASH)" ]; then \
		$(DOCKER) build -f Dockerfile.test -t $(TEST_IMAGE) . && echo "$(TEST_IMAGE_HASH)" > $(TEST_IMAGE_STAMP); \
	fi

deps: test-image ## 📦 Install PHP development dependencies (Composer)
	@if [ ! -f vendor/autoload.php ] || [ "$$(cat vendor/.composer-hash 2>/dev/null)" != "$(DEPS_HASH)" ]; then \
		$(TEST_RUN) composer install --no-interaction --prefer-dist && echo "$(DEPS_HASH)" > vendor/.composer-hash; \
	fi

start: ## ▶️ Start the application with Docker Compose
	$(COMPOSE) up -d --build

stop: ## ⏹️ Stop the application containers
	$(COMPOSE) down

restart: stop start ## 🔄 Restart the application

status: ## 📊 Show the status of the application containers
	$(COMPOSE) ps

logs: ## 📜 Follow the application logs
	$(COMPOSE) logs -f

shell: ## 🐚 Open a shell inside the running application container
	$(COMPOSE) exec immich-slideshow-old-devices sh

build: ## 🏗️ Build the application image
	$(COMPOSE) build

test: deps ## 🧪 Run all tests
	$(TEST_RUN) vendor/bin/phpunit

test-unit: deps ## 🔬 Run unit tests only
	$(TEST_RUN) vendor/bin/phpunit --testsuite Unit

test-integration: deps ## 🔗 Run integration tests only
	$(TEST_RUN) vendor/bin/phpunit --testsuite Integration

test-compat: deps ## 📱 Run ES5/CSS compatibility guardrails
	$(TEST_RUN) vendor/bin/phpunit --testsuite Compatibility

lint: deps ## 🧹 Lint PHP files and validate composer.json
	$(TEST_RUN) sh -c 'set -e; find public tests -name "*.php" -print0 | xargs -0 -n1 php -l; composer validate --no-check-publish'

analyze: deps ## 🔎 Run PHPStan static analysis
	$(TEST_RUN) vendor/bin/phpstan analyse --no-progress

cs: deps ## 🎨 Check PHP code style
	$(TEST_RUN) vendor/bin/php-cs-fixer fix --dry-run --diff --using-cache=no

cs-fix: deps ## 🖌️ Fix PHP code style
	$(TEST_RUN) vendor/bin/php-cs-fixer fix --using-cache=no

audit: test-image ## 🔐 Audit Composer dependencies for vulnerabilities
	$(TEST_RUN) composer audit --no-interaction

coverage: deps ## 📈 Run tests with coverage (PCOV)
	$(TEST_RUN) vendor/bin/phpunit --coverage-text --coverage-filter public

ci: deps lint cs analyze audit test-compat test-unit test-integration ## ⚙️ Run the full CI pipeline locally

clean: ## 🧽 Remove test caches and temporary artifacts
	rm -rf .phpunit.cache .phpunit.result.cache .phpstan.cache .php-cs-fixer.cache
