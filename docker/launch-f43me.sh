# create vhost
bash /tmp/vhost.sh

echo "Launch PHP..."
php-fpm -D

cd /usr/share/nginx/html

echo "Installing assets..."
php bin/console importmap:install
php bin/console asset-map:compile

echo "Setup database..."
php bin/console doctrine:database:create --if-not-exists
php bin/console doctrine:schema:drop --force
php bin/console doctrine:schema:create

echo "Fix runtime permissions..."
chown -R www-data var
chown -R www-data public
chmod -R 777 var/

echo "Ready 🚀 http://localhost:8100/index.php/"
exec nginx -g 'daemon off;'
