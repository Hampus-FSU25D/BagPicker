
FROM wordpress:7.1.5-php8.3-apache

COPY --chown=www-data:www-data theme/bagpicker/ /opt/bagpicker/theme/
COPY --chown=www-data:www-data plugin/bagpicker/ /opt/bagpicker/plugin/
COPY --chown=www-data:www-data catalog/ /opt/bagpicker/catalog/

COPY --chmod=755 docker/bagpicker-entrypoint.sh /usr/local/bin/bagpicker-entrypoint.sh

ENTRYPOINT ["bagpicker-entrypoint.sh"]
CMD ["apache2-foreground"]
