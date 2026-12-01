# Issues

## Create an issue

```bash
gh issue create
gh issue create --title "Bug: login fails on mobile" --body "Steps to reproduce..."
gh issue create --label "bug,priority:high" --assignee alice --milestone "v2.0"
gh issue create --attach ./repro.png    # gh 2.99+: upload an image or video into the body
```

### Issue types, sub-issues, and relationships (gh 2.94+)

```bash
gh issue create --type Bug
gh issue edit 123 --type Bug
gh issue create --parent 100           # create as a sub-issue of #100
gh issue edit 100 --add-sub-issue 123
gh issue create --blocked-by 200
gh issue edit 123 --add-blocking 300
```

Issue types and sub-issues need GitHub.com or GHES 3.17+. Blocked-by and blocking relationships need GHES 3.19+.

## List issues

```bash
gh issue list
gh issue list --state open        # open (default), closed, all
gh issue list --label "bug"
gh issue list --assignee @me
gh issue list --milestone "v2.0"
gh issue list --limit 50
```

## View an issue

```bash
gh issue view 42
gh issue view 42 --web    # open in browser
```

## Comment on an issue

```bash
gh issue comment 42 --body "I can reproduce this on v1.3"
gh issue comment 42 --attach ./repro.png    # gh 2.99+; also on gh issue edit
```

## Close / reopen

```bash
gh issue close 42
gh issue close 42 --comment "Fixed in #123"
gh issue reopen 42
```

## Edit an issue

```bash
gh issue edit 42 --title "Updated title"
gh issue edit 42 --add-label "confirmed" --remove-label "needs-triage"
gh issue edit 42 --add-assignee bob
gh issue edit 42 --milestone "v2.1"
```

## Transfer or delete

```bash
gh issue transfer 42 owner/other-repo
gh issue delete 42 --yes
```

## Pin / unpin

```bash
gh issue pin 42
gh issue unpin 42
```
