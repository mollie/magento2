#!/bin/bash
#
# Starts the Cloudflare tunnel and outputs the public URL when ready.
# Usage: get-tunnel-url.sh <docker-compose-file>
#
# stdout only ever contains the URL, as callers capture it with $(...).
# Everything else goes to stderr.
#
# cloudflared requests a quick tunnel from api.trycloudflare.com exactly once
# and exits when that request fails (rate limit, 5xx, timeout). Without a
# URL, the container is recreated (fresh logs), up to MAX_STARTS starts.
#

set -e

COMPOSE_FILE="${1:-.github/workflows/templates/docker-compose.yml}"
MAX_STARTS=4
RESTART_BACKOFF_SECONDS=30
MAX_ATTEMPTS=30
RETRY_INTERVAL=2

compose() {
  docker compose -f "$COMPOSE_FILE" "$@"
}

find_tunnel_url() {
  compose logs tunnel 2>/dev/null \
    | grep -oP 'https://[a-z0-9-]+\.trycloudflare\.com' \
    | grep -v '^https://api\.' \
    | head -n 1 \
    || true
}

tunnel_container_id() {
  compose ps -a -q tunnel 2>/dev/null | head -n 1
}

is_tunnel_running() {
  local container_id
  container_id=$(tunnel_container_id)
  [ -n "$container_id" ] && [ "$(docker inspect -f '{{.State.Running}}' "$container_id" 2>/dev/null)" = "true" ]
}

dump_tunnel_diagnostics() {
  local container_id
  container_id=$(tunnel_container_id)

  {
    echo "::group::Tunnel container state"
    compose ps -a tunnel || true
    if [ -n "$container_id" ]; then
      docker inspect -f 'status={{.State.Status}} exit_code={{.State.ExitCode}} oom_killed={{.State.OOMKilled}} error="{{.State.Error}}" started_at={{.State.StartedAt}} finished_at={{.State.FinishedAt}}' "$container_id" || true
      docker inspect -f 'image={{.Config.Image}} image_id={{.Image}}' "$container_id" || true
    else
      echo "No tunnel container found"
    fi
    echo "::endgroup::"
    echo "::group::Tunnel container logs"
    compose logs --timestamps tunnel || true
    echo "::endgroup::"
  } >&2
}

wait_for_tunnel_url() {
  local tunnel_url
  for i in $(seq 1 $MAX_ATTEMPTS); do
    tunnel_url=$(find_tunnel_url)
    if [ -n "$tunnel_url" ]; then
      echo "$tunnel_url"
      return 0
    fi
    if ! is_tunnel_running; then
      echo "Tunnel container is not running" >&2
      return 1
    fi
    echo "Attempt $i/$MAX_ATTEMPTS: waiting for tunnel URL..." >&2
    sleep $RETRY_INTERVAL
  done
  echo "Timed out waiting for tunnel URL after $((MAX_ATTEMPTS * RETRY_INTERVAL))s" >&2
  return 1
}

start_tunnel() {
  compose up -d --quiet-pull tunnel >&2
}

recreate_tunnel() {
  compose rm -s -f tunnel >&2
  start_tunnel
}

start_tunnel

for start in $(seq 1 $MAX_STARTS); do
  if wait_for_tunnel_url; then
    exit 0
  fi

  dump_tunnel_diagnostics

  if [ "$start" -lt "$MAX_STARTS" ]; then
    echo "::warning::No tunnel URL on start $start/$MAX_STARTS, recreating the tunnel container" >&2
    sleep $((start * RESTART_BACKOFF_SECONDS))
    recreate_tunnel
  fi
done

echo "ERROR: No tunnel URL after $MAX_STARTS starts of the tunnel container" >&2
exit 1
