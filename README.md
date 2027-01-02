# Laravel MCP Changesets

[![Tests](https://github.com/shahzad-tahir/laravel-mcp-changesets/actions/workflows/tests.yml/badge.svg)](https://github.com/shahzad-tahir/laravel-mcp-changesets/actions/workflows/tests.yml)

A Laravel starter app that lets AI assistants work on your data without giving them write access.

The assistant connects over [MCP](https://modelcontextprotocol.io) and proposes edits as one change set. A person sees the diff and approves or rejects it. Approved edits apply together, and can be reverted.

![The review page: a change set with before and after values, and buttons to approve or reject it](docs/review.png)

It is built on the official [`laravel/mcp`](https://github.com/laravel/mcp) package, with a small product catalog as sample data.

## Why a change set, and not a confirm button

Approving a tool call says "yes, run this". By the time somebody clicks, the data may have changed. A price that was 12.90 when the assistant read it could be 13.50 now, and the approval would overwrite that edit.

Here the approval belongs to the diff:

- **Stale diffs are refused.** Each change set stores the values it was based on. If one of them has moved, nothing in the set is written. The review page lists what moved before anybody clicks approve.
- **It is all or nothing.** Related edits, such as a supplier's lead time and the reorder points that depend on it, apply in one transaction.
- **Reverting is just as careful.** It restores the old values, unless somebody has edited those fields since.
- **Limits are checked twice.** The field allowlist, validation rules and caps (a price may move by at most 20%) run on proposal and again on approval.
- **A token cannot approve.** Review needs a browser login, and by default a different person from the one whose token proposed the change.

## Try it

You need PHP 8.3+ with SQLite, and Composer.

```bash
git clone https://github.com/shahzad-tahir/laravel-mcp-changesets.git
cd laravel-mcp-changesets
composer setup
php artisan serve
```

In a second terminal, create a token and propose a change:

```bash
TOKEN=$(php artisan mcp:token operator@example.com)

curl -s http://localhost:8000/mcp/catalog \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" \
  -H "Accept: application/json, text/event-stream" \
  -d '{"jsonrpc":"2.0","id":1,"method":"tools/call","params":{
        "name":"propose-changes",
        "arguments":{
          "reason":"Notebooks sell out before new stock arrives",
          "changes":[{"type":"product","key":"NOTE-A5","fields":{"reorder_point":55}}]
        }}}'
```

Open the `review_url` from the response and log in as `reviewer@example.com` with the password `password`.

To use a real assistant, add `http://localhost:8000/mcp/catalog` to any MCP client that supports HTTP servers with a bearer token, then ask it something like "Which products are running low, and should their reorder points change?"

## What the assistant can do

| Tool | Token ability | Purpose |
|---|---|---|
| `search-products` | `catalog:read` | Search by SKU or name, or list low stock |
| `list-editable-fields` | `changes:propose` | See what may be proposed, and the limits |
| `propose-changes` | `changes:propose` | Store a change set and get its review link |
| `get-changeset` | `changes:propose` | Check whether its own change set was applied |
| `withdraw-changeset` | `changes:propose` | Take back its own pending change set |

A token without an ability does not see those tools. `php artisan mcp:token EMAIL --read-only` creates a token that can only read. Tokens expire after 30 days unless you pass `--days`.

## How a change set moves

```mermaid
stateDiagram-v2
    [*] --> pending: assistant proposes
    pending --> applied: approved, data unchanged
    pending --> stale: approved, but data or limits moved
    pending --> rejected: reviewer says no
    pending --> withdrawn: assistant takes it back
    pending --> expired: no approval within 24 hours
    applied --> reverted: reviewer reverts
```

Every step is stored with the person, the time and, for proposals, the token name.

## Use it with your own models

Add the model to `config/changesets.php`. Fields you leave out cannot be proposed:

```php
'customer' => [
    'model' => Customer::class,
    'key' => 'number',
    'fields' => [
        'credit_limit' => [
            'rules' => ['required', 'integer:strict', 'min:0'],
            'max_change_percent' => 10,
        ],
    ],
],
```

Then add a read tool beside `SearchProducts`, returning only what an assistant should see. The sample leaves out supplier email addresses for that reason.

Give each field its Eloquent cast. Two values count as the same when they mean the same, whatever the assistant wrote:

| Cast | In the diff | Suggested rules |
|---|---|---|
| `integer`, `boolean`, string | as it is | `integer:strict`, `boolean:strict`, `string` |
| `decimal:2` | `"12.50"`, also for `12.5` | `decimal:0,2` |
| `date` | `2027-01-15` | `date` |
| `datetime` | `2027-01-15T18:00:00+00:00`, in the time zone of the app | `date` |
| Backed enum | its value | `in:small,large` |
| `float` | as it is, but use `decimal` for money | `numeric` |

Arrays and other objects are not supported, and proposing one raises an error that names the field.

The parts worth reading first:

- [`ReviewChangeset`](app/Changesets/ReviewChangeset.php): locking, stale checks, applying and reverting
- [`FieldValues`](app/Changesets/FieldValues.php): how decimals, dates and enums are stored and compared
- [`RecordPolicy`](app/Changesets/RecordPolicy.php): the allowlist, rules and limits
- [`CatalogServer`](app/Mcp/Servers/CatalogServer.php): the MCP server and its tools

## Before you run it in production

- Do not run the seeder. It creates users with known passwords.
- Use MySQL or PostgreSQL. Row locks keep concurrent reviews safe there, while SQLite may answer a simultaneous approval with a "database is locked" error.
- Only fields in the diff are checked for staleness. If a decision depends on another value, such as stock, the reviewer has to look at it.
- Text in your records can contain instructions aimed at the assistant. This app limits what a misled assistant can do, but reviewers still need to read the diff.
- Replace the small login page with your own authentication.

## Tests

```bash
composer test
composer lint
```

CI runs the tests on SQLite, MySQL and PostgreSQL.

## Alternatives

To hold any tool call for approval, look at [Countersign](https://github.com/iftekharmahmudhimu-coder/laravel-countersign) or [Laravel MCP Guard](https://github.com/stvnrlnd/laravel-mcp-guard). They hold the call itself, so they also fit actions with no diff, such as sending an email or a refund.

## License

[MIT](LICENSE)
