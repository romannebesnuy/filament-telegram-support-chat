# Runs Composer and PHP inside Docker (PHP 8.5) so the host PHP is never used.
# Override IMAGE to use any image that has PHP 8.5 and Composer.
IMAGE ?= jewishopenspace/app:local
DOCKER = docker run --rm -t -v "$(CURDIR)":/pkg -w /pkg -u "$$(id -u):$$(id -g)" -e COMPOSER_HOME=/tmp/composer -e HOME=/tmp --entrypoint "" $(IMAGE)

composer:
	$(DOCKER) composer $(c)

install:
	$(DOCKER) composer install --no-interaction

test:
	$(DOCKER) vendor/bin/pest $(c)

lint:
	$(DOCKER) vendor/bin/pint

types:
	$(DOCKER) vendor/bin/phpstan analyse --memory-limit=1G

check: lint types test

.PHONY: composer install test lint types check

# Demo app with seeded conversations at http://localhost:8123/demo-login
serve:
	docker run --rm -t -p 8123:8000 -v "$(CURDIR)":/pkg -w /pkg -u "$$(id -u):$$(id -g)" -e COMPOSER_HOME=/tmp/composer -e HOME=/tmp --entrypoint "" $(IMAGE) composer serve

.PHONY: serve
