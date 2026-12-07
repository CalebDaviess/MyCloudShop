FROM php:8.2-apache

WORKDIR /var/www/html

# Serve home.php directly on / so health checks and Task 7 traffic tests hit PHP directly with HTTP 200
RUN printf "DirectoryIndex home.php index.html index.php\n" > /etc/apache2/conf-available/cloudcart.conf \
    && a2enconf cloudcart

COPY . /var/www/html/

RUN mkdir -p /var/www/html/data && chown -R www-data:www-data /var/www/html/data

EXPOSE 80
