DC = docker compose
.PHONY: up down install install-php migrate seed logs shell-php shell-fe demo-up demo-down demo-logs
DEMO = docker compose -f docker-compose.yml -f docker-compose.demo.yml
up:
	$(DC) up -d --build
down:
	$(DC) down
install-php:
	$(DC) exec --user root php composer install --prefer-dist --no-interaction
	$(DC) exec --user root php sh -c 'chown -R www-data:www-data storage bootstrap/cache'
install: install-php
	$(DC) exec --user root php sh -c 'if ! grep -q "^APP_KEY=base64:" .env; then php artisan key:generate; fi'
	$(DC) exec --user root php php artisan filament:assets
	$(DC) exec --user root php sh -c 'chown -R www-data:www-data storage bootstrap/cache'
	$(DC) exec php php artisan migrate --force
	$(DC) exec php php artisan db:seed --force
	$(DC) exec php php artisan storage:initialize
	$(DC) exec php sh -c 'touch storage/framework/installed'
	$(DC) exec frontend npm ci
	$(DC) up -d --force-recreate php horizon scheduler frontend
migrate:
	$(DC) exec php php artisan migrate
seed:
	$(DC) exec php php artisan db:seed
logs:
	$(DC) logs -f --tail=100
shell-php:
	$(DC) exec php sh
shell-fe:
	$(DC) exec frontend sh
demo-up:
	$(DEMO) up -d --build
	# PHP is recreated with demo env; nginx caches the old container address until restarted.
	$(DEMO) restart nginx edge
demo-down:
	$(DEMO) down
demo-logs:
	$(DEMO) logs -f --tail=100 tunnel edge frontend php
