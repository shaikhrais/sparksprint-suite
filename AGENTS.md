# Spark Sprint repository working instructions

## Mandatory end-of-chat Git branch cleanup

- Prefer the existing `main` branch for small, independently testable changes when repository protection and deployment policy permit. Create a temporary branch only when isolation, review, or testing requires it; never create redundant branches.
- Before reporting a development chat/task as complete, identify every working branch created or used for that task. Synchronize with the latest `main`, resolve conflicts without discarding unrelated work, and run the appropriate tests and security/QA gates. Record the exact pre-merge main commit and release/deployment rollback checkpoint.
- Merge all verified, approved changes into `main` using a non-destructive merge/fast-forward or approved PR. Verify the resulting main commit, CI and any authorized applicable deployment. Do not claim completion until those checks are verified.
- After integration and verification, close/merge any associated PR as appropriate and delete the completed task branch (including its remote branch) after verifying its tip or merged PR is recoverable from main history or an explicit rollback checkpoint. Confirm the branch is absent from the remote list. Do not delete `main`, a branch with unique unmerged changes, or an active deployment/QA/other task branch.
- If CI, conflicts, release approvals, deployment access, or active branch usage prevent closing a branch, preserve it and report the specific blocker, branch name, commit SHA, and next action. Never bypass protections, force-push main, deploy unverified work, or close a branch merely to reduce the count.
- A task's completion summary must state main commit, test/deployment outcome, rollback checkpoint, and branches deleted or retained with reasons. Routine safe cleanup is authorized by the owner's standing branch-closure request.
