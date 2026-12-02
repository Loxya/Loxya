#!/bin/sh
set -e

#
# - Mise en place des tâches CRON
#

echo "[Entrypoint] Génération des tâches CRON..."

LOXYA_CRON_SOURCE="/opt/loxya/server/src/App/Config/CRON.json"
LOXYA_CRON_PATH="/etc/crontabs/loxya"

# - On repart toujours d'un fichier vide.
echo -n '' > "$LOXYA_CRON_PATH"
chown loxya:loxya "$LOXYA_CRON_PATH"
chmod 640 "$LOXYA_CRON_PATH"

if [ -f "$LOXYA_CRON_SOURCE" ]; then
    jq -c '.[]' "$LOXYA_CRON_SOURCE" | while read -r task; do
        time=$(echo "$task" | jq -r '.time // empty')
        command=$(echo "$task" | jq -r '.command')

        if [ -n "$time" ]; then
            # - En développement, les tâches périodiques s'exécutent
            #   toutes les 10 minutes, peu importe la récurrence
            #   initialement prévue (vu que le conteneur de
            #   développement ne tourne pas en permanence).
            schedule="*/10 * * * *"
        else
            minute=$(echo "$task" | jq -r '.minute // "*"')
            hour=$(echo "$task" | jq -r '.hour // "*"')
            day=$(echo "$task" | jq -r '.day // "*"')
            month=$(echo "$task" | jq -r '.month // "*"')
            weekday=$(echo "$task" | jq -r '.weekday // "*"')
            second=$(echo "$task" | jq -r '.second // empty')
            schedule="$minute $hour $day $month $weekday"

            if [ -n "$second" ]; then
                schedule="$second $schedule *"
            fi
        fi
        echo "$schedule /opt/loxya/server/bin/console $command" >> "$LOXYA_CRON_PATH"
    done
    echo "=> $(wc -l < "$LOXYA_CRON_PATH") tâche(s) planifiée(s)."
else
    echo "=> Aucun CRON à configurer."
fi

exec "$@"
