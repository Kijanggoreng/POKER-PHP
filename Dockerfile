FROM php:8.3-apache
RUN a2enmod rewrite headers
RUN printf "display_errors=0\nexpose_php=0\nsession.cookie_httponly=1\nsession.use_strict_mode=1\n" > /usr/local/etc/php/conf.d/poker.ini
WORKDIR /var/www/html
COPY . /var/www/html
RUN sed -i 's/AllowOverride None/AllowOverride All/' /etc/apache2/apache2.conf \
 && printf "DirectoryIndex main.php\nServerTokens Prod\nServerSignature Off\n" > /etc/apache2/conf-enabled/poker.conf \
 && chown -R www-data:www-data /var/www/html
EXPOSE 80
HEALTHCHECK --interval=30s CMD php -r "exit(@file_get_contents('http://localhost/main.php?api=health') ? 0 : 1);"
