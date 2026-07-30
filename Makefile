.DEFAULT_GOAL := help
.PHONY: help install test phpstan cs cs-fix ci clean

PHP ?= php
COMPOSER ?= composer

help: ## Show this help
	@grep -E '^[a-zA-Z_-]+:.*?## .*$$' $(MAKEFILE_LIST) \
		| awk 'BEGIN {FS = ":.*?## "}; {printf "  \033[36m%-10s\033[0m %s\n", $$1, $$2}'

install: ## Install the development dependencies
	$(COMPOSER) install

test: ## Run the test suite
	$(PHP) vendor/bin/phpunit --no-coverage

phpstan: ## Run the static analysis
	$(PHP) vendor/bin/phpstan analyse --no-progress

cs: ## Check the coding standards
	$(PHP) vendor/bin/php-cs-fixer fix --dry-run --diff

cs-fix: ## Fix the coding standards
	$(PHP) vendor/bin/php-cs-fixer fix

ci: cs phpstan test ## Run every quality gate used in CI

clean: ## Remove the generated caches
	rm -rf .phpunit.cache .php-cs-fixer.cache
