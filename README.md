# Approve links in Nextcloud

Generate approval links in Nextcloud.

If you want to get something approved, you can generate an approve link with this app.
The generated link leads to an approval page with a description and 2 buttons to approve or reject.
Clicking on those buttons will perform a request to the approve or reject callback URI.

You can generate a link with this API endpoint:

POST `/ocs/v2.php/apps/approve_links/api/v1/link`

This endpoint can only be used by users and groups that were authorized in the `Administration priviledges`
Approve links generation section in the admin settings.

You must provide the following parameters:

* approveCallbackUri: (string, required) The callback URI to request when the `approve` button is clicked
* rejectCallbackUri: (string, required) The callback URI to request when the `reject` button is clicked
* description: (string, required) The description displayed in the approval page

## Audit log

When the `admin_audit` app is enabled, these actions are written to the audit log. On Nextcloud 36 and later each entry carries the operation id.

| Operation | Logged when |
| --- | --- |
| `approve_links.link.created` | An authorized user generates an approval link (link id and callback URIs) |
| `approve_links.link.approved` | A link is approved and its approve callback was requested successfully |
| `approve_links.link.rejected` | A link is rejected and its reject callback was requested successfully |
