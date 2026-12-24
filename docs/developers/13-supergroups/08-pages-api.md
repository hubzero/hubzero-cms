<!--
status: rewritten
reviewed-against: 2.5-main @ 803a7feeec
reviewed: 2026-12-24
screenshots: none
-->
# Managing pages through the API

A group's pages and page categories can be managed through the hub's
[REST API](../16-api.md) as well as in the page manager on the site: a script
that publishes last night's readings, or a repository whose Markdown becomes
the group's pages. This chapter is for whoever writes that program. It needs
an account that may manage the group's pages, and an application registered
at `/developer` on the hub to get an access token with.

The endpoints work for super groups and for ordinary hub groups, the two
kinds of group that have pages. Every parameter is listed in the
[API reference](../../reference/api/groups.md).

## Who may use it

The same people who may open the page manager on the site:

- a manager of the group;
- a member with a role that has the **Create/Edit Group Pages & Categories**
  permission.

Everybody else gets a 403, for reading too. The endpoints show unpublished
pages, versions waiting for approval and the PHP in a page, none of which a
visitor sees. As on the site, that includes a site administrator who is not a
manager of the group; administrators have the administrator interface. In an
archived group, nobody may.

Reading works with any login the API takes. A change needs an access token,
sent as `Authorization: Bearer <token>`.

## Pages

All paths start with `/api/groups/{id}`, where `{id}` is the group's alias or
its number.

| Request | What it does |
|---|---|
| `GET /pages/list` | Every page but the deleted ones, in order, without their content |
| `POST /pages` | Create a page. Needs a `title` and `content` |
| `GET /pages/{page}` | One page, with the content of its newest version |
| `PUT /pages/{page}` | Change the fields that are sent, and no others |
| `DELETE /pages/{page}` | Delete a page. The pages under it move up |
| `POST /pages/{page}/publish` | Publish a page and those under it |
| `POST /pages/{page}/unpublish` | Unpublish a page and those under it |
| `POST /pages/{page}/home` | Make a page the group's home page |
| `DELETE /pages/{page}/home` | Go back to the home page groups start with |
| `PUT /pages/order` | Put all the pages in order |
| `GET /pages/{page}/versions` | A page's versions, newest first |
| `GET /pages/{page}/versions/{n}` | One version, with its content |
| `POST /pages/{page}/versions/{n}/restore` | Save a copy of a version as the newest |

A body can be a form or, with `Content-Type: application/json`, a JSON object.
To add a page under page 12:

```bash
curl -X POST https://yourhub.org/api/groups/coastal/pages \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"title": "Pier 7", "content": "<p>Readings for pier 7.</p>", "parent": 12}'
```

The answer, with status 201, is the page as it was stored:

```json
{
  "id": 31,
  "gidNumber": 1051,
  "title": "Pier 7",
  "alias": "pier_7",
  "url": "https://yourhub.org/groups/coastal/field_sites/pier_7",
  "parent": 12,
  "depth": 1,
  "home": false,
  "state": 1,
  "privacy": "default",
  "category": 0,
  "comments": 3,
  "template": "",
  "newest_version": 1,
  "approved_version": 1,
  "pending_approval": false,
  "checked_out": null,
  "content": "<p>Readings for pier 7.</p>"
}
```

### Content and approval

Send HTML that starts with a tag, as the page editor does; anything else is
shown as wiki text.

Content goes through what the page editor's does. It is filtered, and content
that differs from the newest version's becomes a new version. The answer has
the content after filtering, which can differ from what you sent.

In a super group, a version with PHP or a `<script>` in it waits for a page
approver, who gets the usual mail; see
[Code in pages and modules](index.md#code-in-pages-and-modules). Until then
`pending_approval` is true, and visitors go on seeing `approved_version`, or
no page when that is null. Nothing in a request can approve a version, and a
version that was not approved is not approved by restoring it.

### Order

`PUT /pages/order` takes every page the list has, once, each with the page it
goes under. Pages under the same one are shown in the order given:

```json
{"order": [
  {"id": 10, "parent": 0},
  {"id": 12, "parent": 0},
  {"id": 31, "parent": 12},
  {"id": 30, "parent": 12}
]}
```

A new page, and one whose `parent` you change, goes last among its new
neighbours.

### The home page

The home page keeps its title, alias and place at the top level, and cannot be
unpublished or deleted: those requests get a 409. Make another page the home
page first. That has to be a published page at the top level with an approved
version.

### Somebody else editing

`checked_out` says who else has the page open in the site's editor, and since
when. As on the site it is a warning and not a lock: a change is saved all
the same, as a new version.

## Categories

| Request | What it does |
|---|---|
| `GET /categories/list` | The group's page categories, with how many pages each has |
| `POST /categories` | Create a category. Needs a `title`; takes a `color` of 3 to 6 hexadecimal digits |
| `GET /categories/{category}` | One category |
| `PUT /categories/{category}` | Change the fields that are sent |
| `DELETE /categories/{category}` | Delete a category. Its pages stay, in no category |

Give a page's `category` the category's number, or 0 for none.

## When a request is refused

The body has a `message` and the status as `code`.

| Status | Why |
|---|---|
| 400 | The body is not a JSON object, though it says it is JSON |
| 401 | The access token has expired or is not valid |
| 403 | Not logged in, not allowed to manage the group's pages, or a change without an access token |
| 404 | No such group, page, version or category, or it is another group's |
| 405 | The path does not take that method |
| 409 | The home page would be changed, a page would end up under itself, or two pages would have the same address |
| 422 | A field is missing or has a value that cannot be used; the message names it |

## Where the code is

The controllers are
[`pagesv1r0.php`](../../../core/components/com_groups/api/controllers/pagesv1r0.php)
and
[`categoriesv1r0.php`](../../../core/components/com_groups/api/controllers/categoriesv1r0.php).
Both extend
[`base.php`](../../../core/components/com_groups/api/controllers/base.php),
which finds the group and checks the caller before any task runs. What they
share with the site's page manager, which has to stay the same on both sides,
is in
[`helpers/pages.php`](../../../core/components/com_groups/helpers/pages.php):
`saveVersion()`, `restoreVersion()`, `needsApproval()` and `logActivity()`.
Who is allowed is `Permissions::canManagePages()` in
[`helpers/permissions.php`](../../../core/components/com_groups/helpers/permissions.php).
