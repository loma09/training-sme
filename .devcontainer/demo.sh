#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
[[ "${CODESPACES:-}" == true ]] || { echo 'Skrip ini khusus Codespaces.' >&2; exit 1; }
env_file=.env.codespaces
case "${1:-start}" in
    credentials)
        echo 'Email: member@training-sme.test atau hr@training-sme.test'
        sed -n 's/^DOCKER_DEMO_PASSWORD=/Kata sandi demo: /p' "$env_file"
        exit
        ;;
    start) ;;
    *) exit 2 ;;
esac
url="https://${CODESPACE_NAME:?}-8018.${GITHUB_CODESPACES_PORT_FORWARDING_DOMAIN:?}"
if [[ ! -s "$env_file" ]]; then
    (
        umask 077
        printf '%s\n' \
            'DOCKER_APP_BIND=127.0.0.1' \
            "DOCKER_APP_URL=$url" \
            'DOCKER_APP_ENV=local' \
            "DOCKER_APP_KEY=base64:$(openssl rand -base64 32)" \
            "DOCKER_DB_PASSWORD=$(openssl rand -hex 24)" \
            "DOCKER_DB_ROOT_PASSWORD=$(openssl rand -hex 24)" \
            'DOCKER_TRUSTED_PROXIES=*' \
            'DOCKER_SESSION_SECURE_COOKIE=true' \
            'DOCKER_MAIL_MAILER=log' \
            "DOCKER_DEMO_PASSWORD=Demo!9$(openssl rand -hex 16)" > "$env_file"
    )
fi
compose=(docker compose -p training-sme-codespaces --env-file "$env_file")
"${compose[@]}" up -d --wait app db
"${compose[@]}" exec -T --user www-data app php artisan migrate --force
for seeder in DemoUserSeeder DemoTrainingSeeder DemoK3TrainingSeeder; do
    "${compose[@]}" exec -T --user www-data app php artisan db:seed --class="$seeder" --force
done
printf 'Portal demo: %s/member/login\n' "$url"
