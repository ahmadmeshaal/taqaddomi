# Repository attribution guard

Enable for this checkout only: `git config --local core.hooksPath .githooks`.
Node.js is required. This does not change global identity or another repository.

The commit-message hook rejects recognized AI author, committer and co-author
identities, including the historical `noreply@anthropic.com` trailer. It does not
rewrite messages, remove human contributors, or inspect third-party licenses.
The shared `.claude/settings.json` disables Claude's automatic commit/PR bylines.
See [Claude Code's attribution settings](https://code.claude.com/docs/en/settings-reference#attribution-commit).

Hooks are local safeguards; `--no-verify`, another clone, GitHub UI operations and
plumbing commands can bypass them. New clones must enable the hook. Review all
incoming history, not just its tip: removing a trailer in a later commit does
not erase an earlier commit.

Published-history cleanup requires the owner's explicit approval and a complete
all-branch mapping. Keep old histories in the verified offline backup; do not
merge or push an outdated branch into cleaned history. Use the approved mapping
and exact force-with-lease targets together, then verify every branch and PR.
Do not rewrite main alone, delete old branches, or use an unrestricted force push.
