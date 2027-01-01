#!/usr/bin/env bash
# Sets the image tag of the api app in one overlay of the consumption-gitops repo.
# Usage: GITOPS_REPO_TOKEN=... update-gitops-tag.sh <environment> <image_tag>
set -euo pipefail

ENVIRONMENT="${1:?environment is required}"
TAG="${2:?image tag is required}"
: "${GITOPS_REPO_TOKEN:?GITOPS_REPO_TOKEN is required}"

KUSTOMIZATION="apps/api/overlays/${ENVIRONMENT}/kustomization.yaml"
WORKDIR="$(mktemp -d)"

# One line per outcome in the run summary (only inside GitHub Actions).
summary() {
  if [[ -n "${GITHUB_STEP_SUMMARY:-}" ]]; then
    echo "- **api → ${ENVIRONMENT}:** $1" >> "$GITHUB_STEP_SUMMARY"
  fi
}

git clone --quiet "https://x-access-token:${GITOPS_REPO_TOKEN}@github.com/janribka-apps/consumption-gitops.git" "$WORKDIR"
cd "$WORKDIR"
git config user.name "github-actions[bot]"
git config user.email "github-actions[bot]@users.noreply.github.com"

if [[ ! -f "$KUSTOMIZATION" ]]; then
  echo "The gitops repo has no ${KUSTOMIZATION}." >&2
  exit 1
fi

# Release runs (REFUSE_OLDER=true) never roll an environment back; only a manual Deploy run does.
if [[ "${REFUSE_OLDER:-}" == "true" ]]; then
  current_tag="$(sed -n 's/^ *newTag: *//p' "$KUSTOMIZATION")"
  current="${current_tag%%-*}"
  new="${TAG%%-*}"
  # Exactly one tag of the form vX.Y.Z-<sha7>; anything else fails rather than guessing.
  if [[ ! "$current_tag" =~ ^v[0-9]+\.[0-9]+\.[0-9]+-[0-9a-f]{7}$ ]]; then
    echo "::error::Can't read the current version from ${KUSTOMIZATION} (newTag: '${current_tag}')."
    summary "refused \`${TAG}\`: can't read the current tag in \`${KUSTOMIZATION}\`"
    exit 1
  fi
  if [[ "$new" != "$current" && "$(printf '%s\n' "$new" "$current" | sort -V | head -n1)" == "$new" ]]; then
    echo "::error::${new} is older than ${current} in ${ENVIRONMENT}; a release run doesn't roll back, use a manual Deploy run."
    summary "refused \`${TAG}\`: older than \`${current_tag}\` (rollback only by a manual Deploy run)"
    exit 1
  fi
fi

sed -i "s|newTag: .*|newTag: ${TAG}|" "$KUSTOMIZATION"

if git diff --quiet; then
  echo "Tag is unchanged, nothing to commit."
  summary "\`${TAG}\` already in \`${KUSTOMIZATION}\` (unchanged)"
  exit 0
fi

git add "$KUSTOMIZATION"
git commit --quiet -m "Deploy api ${TAG} to ${ENVIRONMENT}"

# Another run (also from consumption-web) may have pushed in the meantime: rebase and retry.
for attempt in 1 2 3; do
  if git push --quiet; then
    echo "Pushed ${TAG} to ${ENVIRONMENT} (attempt ${attempt})."
    summary "\`${TAG}\` written to \`${KUSTOMIZATION}\`"
    exit 0
  fi
  echo "Push rejected, rebasing (attempt ${attempt})."
  git pull --rebase --quiet
done

echo "Could not push the tag after 3 attempts." >&2
exit 1
