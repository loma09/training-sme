#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
[[ "${CODESPACES:-}" == true ]] || { echo 'Skrip ini khusus Codespaces.' >&2; exit 1; }
env_file=.env.codespaces
check_env() {
    if ! grep -Eq '^DOCKER_APP_KEY=base64:[A-Za-z0-9+/]{43}=$' "$env_file" 2>/dev/null; then
        echo 'Konfigurasi demo belum siap atau tidak lengkap. Periksa .env.codespaces sebelum melanjutkan.' >&2
        exit 1
    fi
}
case "${1:-start}" in
    credentials)
        check_env
        echo 'Email: member@training-sme.test atau hr@training-sme.test'
        sed -n 's/^DOCKER_DEMO_PASSWORD=/Kata sandi demo: /p' "$env_file"
        exit
        ;;
    start) ;;
    *) exit 2 ;;
esac
url="https://${CODESPACE_NAME:?}-8018.${GITHUB_CODESPACES_PORT_FORWARDING_DOMAIN:?}"
for tool in docker openssl; do
    command -v "$tool" >/dev/null || { echo "$tool tidak tersedia. Periksa Creation Log dan rebuild dev container." >&2; exit 1; }
done
docker compose version >/dev/null
docker info >/dev/null
if [[ ! -e "$env_file" ]]; then
    app_key=$(openssl rand -base64 32)
    db_password=$(openssl rand -hex 24)
    root_password=$(openssl rand -hex 24)
    demo_password=$(openssl rand -hex 16)
    (
        umask 077
        printf '%s\n' \
            'DOCKER_APP_BIND=127.0.0.1' \
            "DOCKER_APP_URL=$url" \
            'DOCKER_APP_ENV=local' \
            "DOCKER_APP_KEY=base64:$app_key" \
            "DOCKER_DB_PASSWORD=$db_password" \
            "DOCKER_DB_ROOT_PASSWORD=$root_password" \
            'DOCKER_TRUSTED_PROXIES=*' \
            'DOCKER_SESSION_SECURE_COOKIE=true' \
            'DOCKER_MAIL_MAILER=log' \
            "DOCKER_DEMO_PASSWORD=Demo!9$demo_password" > "$env_file"
    )
fi
check_env
compose=(docker compose -p training-sme-codespaces --env-file "$env_file")
"${compose[@]}" up -d --wait app db
"${compose[@]}" exec -T --user www-data app php artisan migrate --force
"${compose[@]}" --profile scheduler up -d --wait scheduler
for seeder in DemoUserSeeder DemoTrainingSeeder DemoK3TrainingSeeder; do
    "${compose[@]}" exec -T --user www-data app php artisan db:seed --class="$seeder" --force
done
printf 'Portal demo: %s/member/login\n' "$url"
