FROM nginx:1.27-alpine
COPY public /var/www/html/public
COPY docker/fpm/nginx.conf /etc/nginx/conf.d/default.conf
