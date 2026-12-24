<!--
status: generated
source: core/components/com_groups/api/controllers/
-->

# Groups API

Endpoints under `/api/groups`, from the `com_groups` API controllers. Authenticate with an OAuth bearer token or a session cookie; see the developers book for the API basics.

| Method | Endpoint | Purpose |
|---|---|---|
| `POST` | [`/groups` (v1.0)](#post-groups-v1-0) | Create a group |
| `POST` | [`/groups` (v1.1)](#post-groups-v1-1) | Create a group |
| `GET` | [`/groups/list` (v1.0)](#get-groups-list-v1-0) | Display a list of groups |
| `GET` | [`/groups/list` (v1.1)](#get-groups-list-v1-1) | Display a list of groups |
| `POST` | [`/groups/{group}/{plugin}`](#post-groups-group-plugin) | Create a record for a plugin type |
| `GET` | [`/groups/{group}/{plugin}/list`](#get-groups-group-plugin-list) | Display a list of records for a plugin type |
| `DELETE` | [`/groups/{group}/{plugin}/{id}`](#delete-groups-group-plugin-id) | Delete a record for a plugin type. |
| `PUT` | [`/groups/{group}/{plugin}/{id}`](#put-groups-group-plugin-id) | Update a record for a plugin type. |
| `GET` | [`/groups/{group}/{plugin}/{record_id}`](#get-groups-group-plugin-record-id) | Retrieve a record for a plugin type. |
| `DELETE` | [`/groups/{id}` (v1.0)](#delete-groups-id-v1-0) | Delete a group |
| `DELETE` | [`/groups/{id}` (v1.1)](#delete-groups-id-v1-1) | Delete a group |
| `GET` | [`/groups/{id}` (v1.0)](#get-groups-id-v1-0) | Retrieve a group record |
| `GET` | [`/groups/{id}` (v1.1)](#get-groups-id-v1-1) | Retrieve a group record |
| `PUT` | [`/groups/{id}` (v1.0)](#put-groups-id-v1-0) | Update a group |
| `PUT` | [`/groups/{id}` (v1.1)](#put-groups-id-v1-1) | Update a group |
| `POST` | [`/groups/{id}/categories`](#post-groups-id-categories) | Create a page category |
| `GET` | [`/groups/{id}/categories/list`](#get-groups-id-categories-list) | Display a list of a group's page categories |
| `DELETE` | [`/groups/{id}/categories/{record_id}`](#delete-groups-id-categories-record-id) | Delete a page category |
| `GET` | [`/groups/{id}/categories/{record_id}`](#get-groups-id-categories-record-id) | Retrieve a page category |
| `PUT` | [`/groups/{id}/categories/{record_id}`](#put-groups-id-categories-record-id) | Update a page category |
| `GET` | [`/groups/{id}/members/list`](#get-groups-id-members-list) | Display members of a group |
| `POST` | [`/groups/{id}/pages`](#post-groups-id-pages) | Create a page |
| `GET` | [`/groups/{id}/pages/list`](#get-groups-id-pages-list) | Display a list of a group's pages |
| `PUT` | [`/groups/{id}/pages/order`](#put-groups-id-pages-order) | Put a group's pages in order |
| `DELETE` | [`/groups/{id}/pages/{record_id}`](#delete-groups-id-pages-record-id) | Delete a page |
| `GET` | [`/groups/{id}/pages/{record_id}`](#get-groups-id-pages-record-id) | Retrieve a page |
| `PUT` | [`/groups/{id}/pages/{record_id}`](#put-groups-id-pages-record-id) | Update a page |
| `DELETE` | [`/groups/{id}/pages/{record_id}/home`](#delete-groups-id-pages-record-id-home) | Make a page an ordinary one again |
| `POST` | [`/groups/{id}/pages/{record_id}/home`](#post-groups-id-pages-record-id-home) | Make a page the group's home page |
| `POST` | [`/groups/{id}/pages/{record_id}/publish`](#post-groups-id-pages-record-id-publish) | Publish a page |
| `POST` | [`/groups/{id}/pages/{record_id}/unpublish`](#post-groups-id-pages-record-id-unpublish) | Unpublish a page |
| `GET` | [`/groups/{id}/pages/{record_id}/versions`](#get-groups-id-pages-record-id-versions) | Display a list of a page's versions |
| `GET` | [`/groups/{id}/pages/{record_id}/versions/{revision}`](#get-groups-id-pages-record-id-versions-revision) | Retrieve a version of a page |
| `POST` | [`/groups/{id}/pages/{record_id}/versions/{revision}/restore`](#post-groups-id-pages-record-id-versions-revision-restore) | Restore a version of a page |

## POST /groups (v1.0)

Create a group

API version 1.0, task `create` in [`groupsv1r0.php`](../../../core/components/com_groups/api/controllers/groupsv1r0.php#L116).

| Parameter | Type | Required | Default | Description |
|---|---|---|---|---|
| `cn` | string | yes | — | Group alias that appears in the url for group. Only lowercase alphanumeric chars allowed. |
| `title` | string | yes | — | Group title |
| `tags` | string (comma separated) | no | — | Group tags |
| `public_description` | string | no | — | Group public description |
| `private_description` | string | no | — | Group private description |
| `join_policy` | string | yes | open | Membership join policy |
| `discoverability` | string | yes | visible | Is the group shown in hub searches/listings. |

## POST /groups (v1.1)

Create a group

API version 1.1, task `create` in [`groupsv1r1.php`](../../../core/components/com_groups/api/controllers/groupsv1r1.php#L116).

| Parameter | Type | Required | Default | Description |
|---|---|---|---|---|
| `cn` | string | yes | — | Group alias that appears in the url for group. Only lowercase alphanumeric chars allowed. |
| `title` | string | yes | — | Group title |
| `tags` | string (comma separated) | no | — | Group tags |
| `public_description` | string | no | — | Group public description |
| `private_description` | string | no | — | Group private description |
| `join_policy` | string | yes | open | Membership join policy |
| `discoverability` | string | yes | visible | Is the group shown in hub searches/listings. |

## GET /groups/list (v1.0)

Display a list of groups

API version 1.0, task `list` in [`groupsv1r0.php`](../../../core/components/com_groups/api/controllers/groupsv1r0.php#L26).

| Parameter | Type | Required | Default | Description |
|---|---|---|---|---|
| `limit` | integer | no | 25 | Number of result to return. |
| `start` | integer | no | 0 | Number of where to start returning results. |
| `search` | string | no | — | A word or phrase to search for. |
| `sort` | string | no | created | Field to sort results by. |
| `sort_Dir` | string | no | desc | Direction to sort results by. |
| `fields` | string | no | gidNumber,cn,description,created,created_by | Comma-separated list of fields to return |

## GET /groups/list (v1.1)

Display a list of groups

API version 1.1, task `list` in [`groupsv1r1.php`](../../../core/components/com_groups/api/controllers/groupsv1r1.php#L26).

| Parameter | Type | Required | Default | Description |
|---|---|---|---|---|
| `limit` | integer | no | 25 | Number of result to return. |
| `start` | integer | no | 0 | Number of where to start returning results. |
| `search` | string | no | — | A word or phrase to search for. |
| `sort` | string | no | created | Field to sort results by. |
| `sort_Dir` | string | no | desc | Direction to sort results by. |
| `fields` | string | no | gidNumber,cn,description,created,created_by | Comma-separated list of fields to return |

## POST /groups/{group}/{plugin}

Create a record for a plugin type

API version 1.0, task `create` in [`pluginsv1r0.php`](../../../core/components/com_groups/api/controllers/pluginsv1r0.php#L117).

| Parameter | Type | Required | Default | Description |
|---|---|---|---|---|
| `id` | string | yes | — | Group ID or alias that appears in the url for group. |
| `active` | string | yes | — | Data type. This is the 'active' plugin such as blog, forum, etc. |

## GET /groups/{group}/{plugin}/list

Display a list of records for a plugin type

API version 1.0, task `list` in [`pluginsv1r0.php`](../../../core/components/com_groups/api/controllers/pluginsv1r0.php#L25).

| Parameter | Type | Required | Default | Description |
|---|---|---|---|---|
| `id` | string | yes | — | Group ID or alias that appears in the url for group. |
| `active` | string | yes | — | Data type. This is the 'active' plugin such as blog, forum, etc. |
| `limit` | integer | no | 25 | Number of result to return. |
| `start` | integer | no | 0 | Number of where to start returning results. |

## DELETE /groups/{group}/{plugin}/{id}

Delete a record for a plugin type.

API version 1.0, task `delete` in [`pluginsv1r0.php`](../../../core/components/com_groups/api/controllers/pluginsv1r0.php#L374).

| Parameter | Type | Required | Default | Description |
|---|---|---|---|---|
| `id` | string | yes | — | Group ID or alias that appears in the url for group. |
| `active` | string | yes | — | Data type. This is the 'active' plugin such as blog, forum, etc. |
| `record_id` | integer | yes | — | Unique identifier |

## PUT /groups/{group}/{plugin}/{id}

Update a record for a plugin type.

API version 1.0, task `update` in [`pluginsv1r0.php`](../../../core/components/com_groups/api/controllers/pluginsv1r0.php#L285).

| Parameter | Type | Required | Default | Description |
|---|---|---|---|---|
| `id` | string | yes | — | Group ID or alias that appears in the url for group. |
| `active` | string | yes | — | Data type. This is the 'active' plugin such as blog, forum, etc. |
| `record_id` | integer | yes | — | Unique identifier |

## GET /groups/{group}/{plugin}/{record_id}

Retrieve a record for a plugin type.

API version 1.0, task `read` in [`pluginsv1r0.php`](../../../core/components/com_groups/api/controllers/pluginsv1r0.php#L196).

| Parameter | Type | Required | Default | Description |
|---|---|---|---|---|
| `id` | string | yes | — | Group ID or alias that appears in the url for group. |
| `active` | string | yes | — | Data type. This is the 'active' plugin such as blog, forum, etc. |
| `record_id` | integer | yes | — | Unique identifier |

## DELETE /groups/{id} (v1.0)

Delete a group

API version 1.0, task `delete` in [`groupsv1r0.php`](../../../core/components/com_groups/api/controllers/groupsv1r0.php#L620).

| Parameter | Type | Required | Default | Description |
|---|---|---|---|---|
| `id` | integer | yes | — | Group identifier |

## DELETE /groups/{id} (v1.1)

Delete a group

API version 1.1, task `delete` in [`groupsv1r1.php`](../../../core/components/com_groups/api/controllers/groupsv1r1.php#L645).

| Parameter | Type | Required | Default | Description |
|---|---|---|---|---|
| `id` | integer | yes | — | Group identifier |

## GET /groups/{id} (v1.0)

Retrieve a group record

API version 1.0, task `read` in [`groupsv1r0.php`](../../../core/components/com_groups/api/controllers/groupsv1r0.php#L300).

| Parameter | Type | Required | Default | Description |
|---|---|---|---|---|
| `id` | integer | yes | — | Group unique identifier |
| `fields` | string | no | gidNumber,cn,description,created,created_by | Comma-separated list of fields to return |

## GET /groups/{id} (v1.1)

Retrieve a group record

API version 1.1, task `read` in [`groupsv1r1.php`](../../../core/components/com_groups/api/controllers/groupsv1r1.php#L300).

| Parameter | Type | Required | Default | Description |
|---|---|---|---|---|
| `id` | integer | yes | — | Group unique identifier |
| `fields` | string | no | gidNumber,cn,description,created,created_by | Comma-separated list of fields to return |

## PUT /groups/{id} (v1.0)

Update a group

API version 1.0, task `update` in [`groupsv1r0.php`](../../../core/components/com_groups/api/controllers/groupsv1r0.php#L452).

| Parameter | Type | Required | Default | Description |
|---|---|---|---|---|
| `id` | integer | yes | — | Group identifier |
| `title` | string | yes | — | Group title |
| `tags` | string (comma separated) | no | — | Group tags |
| `public_description` | string | no | — | Group public description |
| `private_description` | string | no | — | Group private description |
| `join_policy` | string | yes | open | Membership join policy |
| `discoverability` | string | yes | visible | Is the group shown in hub searches/listings. |

## PUT /groups/{id} (v1.1)

Update a group

API version 1.1, task `update` in [`groupsv1r1.php`](../../../core/components/com_groups/api/controllers/groupsv1r1.php#L477).

| Parameter | Type | Required | Default | Description |
|---|---|---|---|---|
| `id` | integer | yes | — | Group identifier |
| `title` | string | yes | — | Group title |
| `tags` | string (comma separated) | no | — | Group tags |
| `public_description` | string | no | — | Group public description |
| `private_description` | string | no | — | Group private description |
| `join_policy` | string | yes | open | Membership join policy |
| `discoverability` | string | yes | visible | Is the group shown in hub searches/listings. |

## POST /groups/{id}/categories

Create a page category

API version 1.0, task `create` in [`categoriesv1r0.php`](../../../core/components/com_groups/api/controllers/categoriesv1r0.php#L57).

| Parameter | Type | Required | Default | Description |
|---|---|---|---|---|
| `id` | string | yes | — | Group ID or alias |
| `title` | string | yes | — | Category title, up to 255 characters |
| `color` | string | no | — | Color the page list marks its pages with: 3 to 6 hexadecimal digits, or empty for none |

## GET /groups/{id}/categories/list

Display a list of a group's page categories

API version 1.0, task `list` in [`categoriesv1r0.php`](../../../core/components/com_groups/api/controllers/categoriesv1r0.php#L23).

| Parameter | Type | Required | Default | Description |
|---|---|---|---|---|
| `id` | string | yes | — | Group ID or alias |

## DELETE /groups/{id}/categories/{record_id}

Delete a page category

API version 1.0, task `delete` in [`categoriesv1r0.php`](../../../core/components/com_groups/api/controllers/categoriesv1r0.php#L167).

| Parameter | Type | Required | Default | Description |
|---|---|---|---|---|
| `id` | string | yes | — | Group ID or alias |
| `record_id` | integer | yes | — | Category ID |

## GET /groups/{id}/categories/{record_id}

Retrieve a page category

API version 1.0, task `read` in [`categoriesv1r0.php`](../../../core/components/com_groups/api/controllers/categoriesv1r0.php#L95).

| Parameter | Type | Required | Default | Description |
|---|---|---|---|---|
| `id` | string | yes | — | Group ID or alias |
| `record_id` | integer | yes | — | Category ID |

## PUT /groups/{id}/categories/{record_id}

Update a page category

API version 1.0, task `update` in [`categoriesv1r0.php`](../../../core/components/com_groups/api/controllers/categoriesv1r0.php#L121).

| Parameter | Type | Required | Default | Description |
|---|---|---|---|---|
| `id` | string | yes | — | Group ID or alias |
| `record_id` | integer | yes | — | Category ID |
| `title` | string | no | — | Category title, up to 255 characters |
| `color` | string | no | — | Color the page list marks its pages with: 3 to 6 hexadecimal digits, or empty for none |

## GET /groups/{id}/members/list

Display members of a group

API version 1.0, task `list` in [`membersv1r0.php`](../../../core/components/com_groups/api/controllers/membersv1r0.php#L24).

| Parameter | Type | Required | Default | Description |
|---|---|---|---|---|
| `id` | integer | yes | 0 | Group identifier |
| `list` | string | no | — | Comma-separated list of member status |
| `start` | integer | no | 0 | Number of where to start returning results. |

## POST /groups/{id}/pages

Create a page

API version 1.0, task `create` in [`pagesv1r0.php`](../../../core/components/com_groups/api/controllers/pagesv1r0.php#L51).

| Parameter | Type | Required | Default | Description |
|---|---|---|---|---|
| `id` | string | yes | — | Group ID or alias |
| `title` | string | yes | — | Page title, up to 100 characters. The home page keeps its own. |
| `content` | string | yes | — | Page content, as HTML. It is filtered as on the site; in a super group, content with PHP or scripts is saved but not shown until a page approver has approved it. |
| `alias` | string | no | — | Last part of the page's address. Cleaned, and changed when it is taken; made from the title when empty. |
| `parent` | integer | no | 0 | ID of the page to put this one under, last among its pages; 0 for the top level. |
| `category` | integer | no | 0 | ID of one of the group's page categories; 0 for none. |
| `state` | integer | no | 1 | Whether the page is published. |
| `privacy` | string | no | default | Who may read the page: whoever may see the group's overview, or members only. A new page in a group that is not open and visible starts as members only. |
| `comments` | integer | no | 3 | Comments: 0 for none, 1 to allow them, 2 to lock them, 3 to follow the group's setting. |
| `template` | string | no | — | Super groups only: name of one of the group's page templates, without .php. |

## GET /groups/{id}/pages/list

Display a list of a group's pages

API version 1.0, task `list` in [`pagesv1r0.php`](../../../core/components/com_groups/api/controllers/pagesv1r0.php#L29).

| Parameter | Type | Required | Default | Description |
|---|---|---|---|---|
| `id` | string | yes | — | Group ID or alias |

## PUT /groups/{id}/pages/order

Put a group's pages in order

API version 1.0, task `order` in [`pagesv1r0.php`](../../../core/components/com_groups/api/controllers/pagesv1r0.php#L338).

| Parameter | Type | Required | Default | Description |
|---|---|---|---|---|
| `id` | string | yes | — | Group ID or alias |
| `order` | array | yes | — | The pages in order, each an object with an id and a parent (0 for the top level). In a form: order[0][id]=4&order[0][parent]=0&order[1][id]=7&order[1][parent]=4 |

## DELETE /groups/{id}/pages/{record_id}

Delete a page

API version 1.0, task `delete` in [`pagesv1r0.php`](../../../core/components/com_groups/api/controllers/pagesv1r0.php#L295).

| Parameter | Type | Required | Default | Description |
|---|---|---|---|---|
| `id` | string | yes | — | Group ID or alias |
| `record_id` | integer | yes | — | Page ID |

## GET /groups/{id}/pages/{record_id}

Retrieve a page

API version 1.0, task `read` in [`pagesv1r0.php`](../../../core/components/com_groups/api/controllers/pagesv1r0.php#L158).

| Parameter | Type | Required | Default | Description |
|---|---|---|---|---|
| `id` | string | yes | — | Group ID or alias |
| `record_id` | integer | yes | — | Page ID |

## PUT /groups/{id}/pages/{record_id}

Update a page

API version 1.0, task `update` in [`pagesv1r0.php`](../../../core/components/com_groups/api/controllers/pagesv1r0.php#L187).

| Parameter | Type | Required | Default | Description |
|---|---|---|---|---|
| `id` | string | yes | — | Group ID or alias |
| `record_id` | integer | yes | — | Page ID |
| `title` | string | no | — | Page title, up to 100 characters. The home page keeps its own. |
| `content` | string | no | — | Page content, as HTML. It is filtered as on the site; in a super group, content with PHP or scripts is saved but not shown until a page approver has approved it. |
| `alias` | string | no | — | Last part of the page's address. Cleaned, and changed when it is taken; made from the title when empty. |
| `parent` | integer | no | — | ID of the page to put this one under, last among its pages; 0 for the top level. |
| `category` | integer | no | — | ID of one of the group's page categories; 0 for none. |
| `state` | integer | no | — | Whether the page is published. |
| `privacy` | string | no | — | Who may read the page: whoever may see the group's overview, or members only. A new page in a group that is not open and visible starts as members only. |
| `comments` | integer | no | — | Comments: 0 for none, 1 to allow them, 2 to lock them, 3 to follow the group's setting. |
| `template` | string | no | — | Super groups only: name of one of the group's page templates, without .php. |

## DELETE /groups/{id}/pages/{record_id}/home

Make a page an ordinary one again

API version 1.0, task `unsethome` in [`pagesv1r0.php`](../../../core/components/com_groups/api/controllers/pagesv1r0.php#L514).

| Parameter | Type | Required | Default | Description |
|---|---|---|---|---|
| `id` | string | yes | — | Group ID or alias |
| `record_id` | integer | yes | — | Page ID |

## POST /groups/{id}/pages/{record_id}/home

Make a page the group's home page

API version 1.0, task `sethome` in [`pagesv1r0.php`](../../../core/components/com_groups/api/controllers/pagesv1r0.php#L470).

| Parameter | Type | Required | Default | Description |
|---|---|---|---|---|
| `id` | string | yes | — | Group ID or alias |
| `record_id` | integer | yes | — | Page ID |

## POST /groups/{id}/pages/{record_id}/publish

Publish a page

API version 1.0, task `publish` in [`pagesv1r0.php`](../../../core/components/com_groups/api/controllers/pagesv1r0.php#L414).

| Parameter | Type | Required | Default | Description |
|---|---|---|---|---|
| `id` | string | yes | — | Group ID or alias |
| `record_id` | integer | yes | — | Page ID |

## POST /groups/{id}/pages/{record_id}/unpublish

Unpublish a page

API version 1.0, task `unpublish` in [`pagesv1r0.php`](../../../core/components/com_groups/api/controllers/pagesv1r0.php#L442).

| Parameter | Type | Required | Default | Description |
|---|---|---|---|---|
| `id` | string | yes | — | Group ID or alias |
| `record_id` | integer | yes | — | Page ID |

## GET /groups/{id}/pages/{record_id}/versions

Display a list of a page's versions

API version 1.0, task `versions` in [`pagesv1r0.php`](../../../core/components/com_groups/api/controllers/pagesv1r0.php#L548).

| Parameter | Type | Required | Default | Description |
|---|---|---|---|---|
| `id` | string | yes | — | Group ID or alias |
| `record_id` | integer | yes | — | Page ID |

## GET /groups/{id}/pages/{record_id}/versions/{revision}

Retrieve a version of a page

API version 1.0, task `version` in [`pagesv1r0.php`](../../../core/components/com_groups/api/controllers/pagesv1r0.php#L585).

| Parameter | Type | Required | Default | Description |
|---|---|---|---|---|
| `id` | string | yes | — | Group ID or alias |
| `record_id` | integer | yes | — | Page ID |
| `revision` | integer | yes | — | Version number |

## POST /groups/{id}/pages/{record_id}/versions/{revision}/restore

Restore a version of a page

API version 1.0, task `restore` in [`pagesv1r0.php`](../../../core/components/com_groups/api/controllers/pagesv1r0.php#L625).

| Parameter | Type | Required | Default | Description |
|---|---|---|---|---|
| `id` | string | yes | — | Group ID or alias |
| `record_id` | integer | yes | — | Page ID |
| `revision` | integer | yes | — | Version number |
