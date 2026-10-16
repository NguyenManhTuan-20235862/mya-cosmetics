FROM nginx:1.28.0-alpine
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY docker/nginx/laravel.conf /etc/nginx/laravel.conf
# Published Filament assets must also exist in the nginx image.
COPY --from=backend_assets /var/www/html/public/ /var/www/html/public/
