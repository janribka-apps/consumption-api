@AGENTS.md

# Claude Code additions

- `.claude/rules/*.md` are thin files that import `ai/rules/*.md` and load automatically by path
  (`paths:` frontmatter). Edit the rule text in `ai/rules/`, never in `.claude/rules/`.
- Claude also loads the parent `repos/CLAUDE.md` (global rules); they are not repeated here.
