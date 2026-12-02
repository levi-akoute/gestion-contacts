FROM php:8.2-apache
COPY src/ /var/www/html/
# Dossier des donnees (fichiers JSON) : hors du site, modifiable par Apache
RUN mkdir -p /var/www/data && chown www-data:www-data /var/www/data
