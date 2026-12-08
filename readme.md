# Potomac Preview Links for WordPress

**Version:** 1.0.1

**Tested up to:** WordPress 7.0.2

**Author:** Potomac Technologies, LLC

## Overview

Potomac Preview Links lets site administrators and editors share an unpublished page or post through a secret, expiring link. Anyone who holds the link can view the draft without logging in. The content stays a draft, is never indexed or cached, and the link stops working when it expires, is revoked, or the content is published.

The plugin is built for client review. A reviewer such as an owner or marketing lead can be sent a single URL to compare a draft against the live site, with no WordPress account required.

---

## Key Features

* **No login required:** The link opens the draft for anyone who has it. The page remains unpublished and nothing changes in the content.
* **Expiring links:** Each link expires after a set number of days (default 14, configurable up to 90). Expired links are removed automatically 30 days later.
* **Edit-screen box:** A "Preview links" box on the page and post edit screen creates, copies, renews and revokes links without leaving the editor.
* **Management screen:** Tools > Preview Links lists every link with its label, expiry, view count and last viewed time. Links can be created with a label (for example, the reviewer's name) and a custom expiry.
* **Renew without changing the URL:** Renewing extends the expiry and keeps the same link, so a URL that has already been shared stays valid.
* **Revoke instantly:** Revoking a link ends access immediately. Several links can exist for one draft, so each reviewer can receive their own and be revoked separately.
* **Automatic cleanup:** Links are removed when the content is published or deleted, so an old link cannot reveal the content if it is later returned to draft.
* **Role aware:** Users can only create, renew or revoke links for content they are allowed to edit. Only users who can manage options can change the plugin settings.
* **Works with page builders:** The link renders the draft through the normal theme template, so Elementor and other builder layouts display as they will when published.
* **Any public content type:** Pages and posts by default. Custom post types can be enabled in the settings.
* **WP-CLI:** `wp preview-links create|list|renew|revoke` for administrators who work from the command line.
* **Automated GitHub Updates:** Integrates with the Plugin Update Checker library to pull new releases directly from GitHub.

---

## Requirements

* WordPress 5.8 or higher.
* PHP 7.4 or higher.

---

## Installation

1. Download `potomac-preview-links.zip` from the [latest release](https://github.com/rosspotomactech/potomac-preview-links/releases/latest).
2. In WordPress, navigate to Plugins > Add New Plugin > Upload Plugin, choose the ZIP file, and select Install Now.
3. Select Activate Plugin.

Later versions are offered on the Plugins screen as standard updates.

---

## Usage

### Create a link from the editor

1. Open the draft in the WordPress editor.
2. In the **Preview links** box, select **Create preview link**.
3. Select **Copy** next to the link and send it to the reviewer.

### Create a link with a label and expiry

1. Navigate to Tools > Preview Links.
2. Choose the page or post, enter an optional label, and choose the expiry.
3. Select **Create preview link**, then copy the link from the table.

### Renew or revoke a link

On Tools > Preview Links, choose a number of days and select **Renew** to extend a link from today, or select **Revoke** to end access immediately.

---

## Settings

Settings appear at the bottom of Tools > Preview Links for users who can manage options.

| Setting | Description |
| --- | --- |
| Default expiry (days) | Expiry that is preselected when a link is created. |
| Longest allowed expiry (days) | No link can last longer than this value. The upper limit is 90 days. |
| Content types | Content types that can have preview links. Pages and posts are enabled by default. |

---

## WP-CLI

```sh
wp preview-links create 123 --days=14 --label="Reviewer name"
wp preview-links list [--post=123]
wp preview-links renew 123 --days=14      # a post ID renews every link for that post; a link ID renews one
wp preview-links revoke 123               # a post ID or a link ID
```

The `pt_draft_preview_link()` and `pt_draft_preview_revoke()` functions from the earlier Potomac draft-preview mu-plugin remain available for `wp eval`. Links created by that mu-plugin are imported automatically when this plugin is activated, so URLs that were already shared continue to work. Remove the mu-plugin after activating this plugin.

---

## Security considerations

* **The link is the credential.** Anyone who holds a link can view that one draft until it expires or is revoked. Send links only to the intended reviewer, and use a short expiry. A link grants no access to the administrative area, to other content, or to any account.
* **Tokens are 40 random characters** generated with `wp_generate_password()` and compared in constant time. A token is valid for one specific page or post only.
* **Only unpublished content is affected.** Links reveal items with a status of draft, pending or scheduled. Private and password-protected content is not revealed.
* **Previews are never cached or indexed.** Preview responses send no-cache headers, `noindex, nofollow`, and `Referrer-Policy: no-referrer`, so the link is not passed to other sites through links on the page.
* **Management requires capability and a nonce.** Every create, renew, revoke and settings action verifies a nonce and checks that the user can edit the content.
* **Tokens are stored in the WordPress database** in the `ptpl_links` option so the link can be shown again on request. Anyone with database access can already read the draft content itself.
* **View counts are approximate.** Link scanners and chat or email previews can load a link before the reviewer does.

Report vulnerabilities as described in [SECURITY.md](SECURITY.md).

---

## Data removed on uninstall

Deleting the plugin from the Plugins screen removes the `ptpl_links`, `ptpl_stats`, `ptpl_settings` and `ptpl_legacy_imported` options and the scheduled cleanup task. Deactivating the plugin keeps them.

---

## Changelog

### 1.0.1

* Security: generate preview tokens directly with `random_bytes()` (CSPRNG) so tokens cannot be intercepted by `random_password` filters.
* Security: send `no-referrer`, `noindex`, and `nocache` headers whenever a `pt_preview` token parameter is present (even if expired or invalid), and enforce capability checks before reporting missing links.
* Fix: validate that the target post still exists and is unpublished before renewing a link, guard `get_post_status_object()` against `null` in the admin UI, and fall back gracefully if the `mbstring` extension is unavailable.

### 1.0.0

* Initial release.

---

## License

Potomac Preview Links is released under the GNU General Public License v3.0. See [LICENSE](LICENSE).

Prepared by [Potomac Technologies, LLC](https://potomactech.net).
