#!/usr/bin/env bash
# Sets the image tag of the api app in one overlay of the consumption-gitops repo.
# Usage: GITOPS_REPO_TOKEN=... update-gitops-tag.sh <environment> <image_tag>
set -euo pipefail

ENVIRONMENT="${1:?environment is required}"
TAG="${2:?image tag is required}"
: "${GITOPS_REPO_TOKEN:?GITOPS_REPO_TOKEN is required}"

KUSTOMIZATION="apps/api/overlays/${ENVIRONMENT}/kustomization.yaml"
WORKDIR="$(mktemp -d)"

git clone --quiet "https://x-access-token:${GITOPS_REPO_TOKEN}@github.com/janribka-apps/consumption-gitops.git" "$WORKDIR"
cd "$WORKDIR"
git config user.name "github-actions[bot]"
git config user.email "github-actions[bot]@users.noreply.github.com"

if [[ ! -f "$KUSTOMIZATION" ]]; then
  echo "The gitops repo has no ${KUSTOMIZATION}." >&2
  exit 1
fi

sed -i "s|newTag: .*|newTag: ${TAG}|" "$KUSTOMIZATION"

if git diff --quiet; then
  echo "Tag is unchanged, nothing to commit."
  exit 0
fi

git add "$KUSTOMIZATION"
git commit --quiet -m "Deploy api ${TAG} to ${ENVIRONMENT}"

# Another run (also from consumption-web) may have pushed in the meantime: rebase and retry.
for attempt in 1 2 3; do
  if git push --quiet; then
    echo "Pushed ${TAG} to ${ENVIRONMENT} (attempt ${attempt})."
    exit 0
  fi
  echo "Push rejected, rebasing (attempt ${attempt})."
  git pull --rebase --quiet
done

echo "Could not push the tag after 3 attempts." >&2
exit 1
