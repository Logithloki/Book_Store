#!/bin/sh
set -eu

cd /var/www

if [ "${BOOKHIVE_REPORT_EGRESS:-0}" = 1 ]; then
    php -r '
        $response = @file_get_contents("https://api.ipify.org", false, stream_context_create(["http" => ["timeout" => 5]]));
        $address = trim((string) $response);
        if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            fwrite(STDOUT, "BookHive Railway outbound IPv4: {$address}\n");
        } else {
            fwrite(STDERR, "BookHive could not determine Railway outbound IPv4.\n");
        }
    '
fi

if [ "${BOOKHIVE_SEED_DEMO:-0}" != 1 ]; then
    exit 0
fi

attempt=1
until php artisan db:seed --class=BookHiveDemoSeeder --force --no-interaction >/dev/null 2>&1; do
    if [ "$attempt" -ge 40 ]; then
        printf '%s\n' 'The BookHive demo catalog could not be seeded. Check the Atlas access list and database configuration.' >&2
        exit 1
    fi
    printf 'Waiting for the BookHive catalog database, attempt %s.\n' "$attempt"
    attempt=$((attempt + 1))
    sleep 5
done

printf '%s\n' 'BookHive demo catalog is ready.'
