# Production image for TutorBuddy (PHP + Apache) — Railway ready
FROM php:8.2-apache

RUN docker-php-ext-install mysqli pdo pdo_mysql \
 && a2enmod rewrite headers \
 && sed -i 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf

COPY . /var/www/html/

COPY docker/start.sh /usr/local/bin/start-tutorbuddy.sh
RUN sed -i 's/\r$//' /usr/local/bin/start-tutorbuddy.sh \
 && chmod +x /usr/local/bin/start-tutorbuddy.sh \
 && chown -R www-data:www-data /var/www/html \
 && find /var/www/html -type d -exec chmod 755 {} \; \
 && find /var/www/html -type f -exec chmod 644 {} \; \
 && chmod +x /usr/local/bin/start-tutorbuddy.sh \
 && mkdir -p /var/www/html/uploads/profile \
 && chown -R www-data:www-data /var/www/html/uploads \
 && rm -f /var/www/html/.env

EXPOSE 80
CMD ["/usr/local/bin/start-tutorbuddy.sh"]
