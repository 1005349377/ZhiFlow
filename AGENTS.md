# ZhiFlow Agent Rules

## Project
- Product: ZhiFlow（知枢），知识产权行业 CRM。
- Language: Simplified Chinese.
- Follow PROJECT_SPEC.md as the product and technical baseline.
- Do not change approved architecture without explaining impact and receiving approval.

## Context Discipline
- At task start, read AGENTS.md and .agent/CURRENT.md.
- Read PROJECT_SPEC.md only for initialization, architecture or relevant product questions.
- Load docs and source files only when relevant to the current task.
- Never replay or paste the entire chat history.
- Do not scan or read the entire repository by default.
- Search first, then read the smallest relevant file range.
- Do not repeat unchanged context.

## Task Workflow
1. Understand scope and acceptance criteria.
2. Inspect relevant code and dependencies.
3. Provide a concise plan for non-trivial tasks.
4. Implement the smallest safe change.
5. Run relevant tests and inspect the diff.
6. Update CURRENT.md and TASKS.md.
7. Update affected docs when contracts or business rules change.
8. Report changed files, tests, risks and next step.

## Engineering
- Frontend: Next.js + TypeScript + shadcn/ui.
- Backend: Laravel 12 + PHP 8.3.
- Database: MySQL 8.
- Cache/Queue: Redis.
- Local runtime: Ubuntu 22.04（Linux），开发机原规范为 Windows 11，见 .agent/DECISIONS.md。
- Use migrations for schema changes.
- Enforce authorization and tenant scope on the backend.
- Never trust frontend permissions or calculated totals.
- Never claim tests passed unless they were executed.
- Do not modify unrelated files.

## Safety
- Do not expose secrets, credentials or personal data in logs.
- Do not perform destructive database or file operations without approval.
- Do not delete business records with financial, contract or case history.
