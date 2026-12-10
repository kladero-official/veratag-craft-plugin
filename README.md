<div align="center">
  <a href="https://vera-tag.com">
    <img src="docs/images/vera-tag-wordmark.svg" alt="vera[tag]" width="250">
  </a>

  <h1>AI content disclosures, seamlessly connected to Craft CMS.</h1>

  <p>
    The official <strong>vera[tag] Craft CMS plugin</strong> by <strong>Kladero GmbH</strong>.<br>
    Synchronize disclosure data from vera[tag], manage your connection in the Craft control panel,
    and deliver language-aware AI content disclosures to website visitors.
  </p>

  <p>
    <a href="https://vera-tag.com"><strong>Explore vera[tag]</strong></a>
    &nbsp;·&nbsp;
    <a href="#getting-started"><strong>Get started</strong></a>
    &nbsp;·&nbsp;
    <a href="#build-from-source"><strong>Build from source</strong></a>
    &nbsp;·&nbsp;
    <a href="#how-it-works"><strong>How it works</strong></a>
  </p>

  <p>
    <img alt="Release 1.0.0" src="https://img.shields.io/badge/release-1.0.0-0066FF?style=flat-square">
    <img alt="Craft CMS 5.12" src="https://img.shields.io/badge/Craft_CMS-5.12-E5422B?style=flat-square&logo=craftcms&logoColor=white">
    <img alt="PHP 8.4" src="https://img.shields.io/badge/PHP-8.4-777BB4?style=flat-square&logo=php&logoColor=white">
    <img alt="License GPL version 2 or later" src="https://img.shields.io/badge/license-GPLv2%2B-002255?style=flat-square">
    <img alt="Source available" src="https://img.shields.io/badge/source-available-10B981?style=flat-square">
  </p>
</div>

![vera[tag] Craft CMS plugin — product overview](docs/images/veratag-craft-banner.png)

> **Disclosure data belongs in one place.** Manage your AI content disclosures in the vera[tag] platform; let the Craft CMS plugin take care of synchronization and delivery on your website.

---

## At a glance

| Capability | Description |
| :-- | :-- |
| **Centralized disclosure management** | Connect a Craft site to its corresponding vera[tag] channel. |
| **Automatic synchronization** | Periodically fetch current disclosure data from the platform with a Craft console command. |
| **Optional push updates** | Receive authenticated changes from vera[tag] without waiting for the next scheduled pull. |
| **Language-aware delivery** | Use the site's language or visitors' preferred languages, according to the configured mode and available disclosure translations. |
| **Content visibility** | Review synchronized content and disclosure-related issues in the control panel. |
| **Integrated administration** | Manage connection settings, verification, synchronization, and disclosure status in a dedicated control-panel section. |

### Explore the admin experience

<table>
  <tr>
    <td width="50%" valign="top">
      <img src="docs/images/craft-general.png" alt="vera[tag] General page showing the channel and connection overview" width="100%"><br>
      <strong>01 — General</strong><br>
      <sub>Connection overview, channel information, and synchronization status.</sub>
    </td>
    <td width="50%" valign="top">
      <img src="docs/images/craft-content.png" alt="vera[tag] Content page with synchronized content and disclosure information" width="100%"><br>
      <strong>02 — Content</strong><br>
      <sub>Content overview, disclosure status, and render-script information.</sub>
    </td>
  </tr>
  <tr>
    <td width="50%" valign="top">
      <img src="docs/images/craft-synchronization.png" alt="vera[tag] Synchronization page showing pull and push activity" width="100%"><br>
      <strong>03 — Synchronization</strong><br>
      <sub>Latest pull and push activity, with status and diagnostics.</sub>
    </td>
    <td width="50%" valign="top">
      <img src="docs/images/craft-settings.png" alt="vera[tag] Settings page with plugin configuration" width="100%"><br>
      <strong>04 — Settings</strong><br>
      <sub>Domain verification, API connection, optional push, language preferences, and setup status.</sub>
    </td>
  </tr>
</table>

---

## Getting started

### Requirements

| For a Craft installation | Requirement |
| :-- | :-- |
| **Craft CMS** | **5.12.2 or newer within 5.12.x** (`>=5.12.2 <5.13.0`) |
| **PHP** | **8.4** (`>=8.4.0 <8.5.0`) with the `json` and `mbstring` extensions |
| **Server** | A publicly reachable HTTPS site, outbound HTTPS, writable Craft storage, a configured security key, shell access with Composer, and a way to run cron |
| **Administrator** | A Craft admin with the **Manage vera[tag]** permission |
| **vera[tag]** | A vera[tag] account and a Craft CMS-enabled channel |

> **Note:** Node.js is **not** required on a Craft server. It is needed only if you want to build the plugin ZIP from this source repository.

### 1. Install the plugin

In your Craft project directory:

```bash
composer require kladero/veratag-craft-plugin
php craft plugin/install veratag
```

If the package is not yet available from your package registry, add this repository first:

```bash
composer config repositories.veratag vcs https://github.com/kladero-official/veratag-craft-plugin
```

**Prefer a ZIP?** Download the release ZIP from the [GitHub releases page](https://github.com/kladero-official/veratag-craft-plugin/releases), unpack it as `packages/veratag` in your project, register it as a Composer path repository (`composer config repositories.veratag path packages/veratag`), and require `kladero/veratag-craft-plugin:*@dev`. Then install the plugin as above.

Installing the plugin creates its database tables. The **vera[tag]** entry then appears in the control-panel navigation.

### 2. Prepare the server (one-time)

Some steps are automatic and some need an administrator with server access:

| Step | Automatic? | What to do |
| :-- | :-- | :-- |
| Database tables | On installation | Nothing. |
| System cron | **Manual, once** | Run `php craft veratag/sync/run-due` every five minutes as the same user that runs Craft. Without it, no scheduled pull happens. |
| Craft storage | Usually in place | `storage/` must be writable by the PHP user. Renderer scripts are kept there. |
| Template tags | **Manual check** | Your site templates must output Craft's `head()` and `endBody()` tags, otherwise disclosures cannot be added to the page. |
| `Authorization` header for push | **Manual** | Only needed for push. See [step 4](#4-choose-your-synchronization-setup). |

An example cron entry:

```cron
*/5 * * * * cd /absolute/path/to/craft-project && /usr/bin/php craft veratag/sync/run-due >> /var/log/veratag-craft-sync.log 2>&1
```

The **Extension setup** section in **Settings** checks whether the scheduled command has run recently and whether renderer storage is writable. It cannot test your templates or web-server rules.

### 3. Connect your vera[tag] channel

1. Open **vera[tag]** in the Craft control panel.
2. Copy the verification token from the [vera[tag] platform](https://vera-tag.com), enter it under **Settings → Verification File**, and select **Configure**. The plugin serves it at `/.well-known/veratag-verify-{token}.txt`.
3. Complete domain verification in the platform, which then issues the API key for your channel.
4. Save the API key under **Settings → Pull Synchronization API Key**. Saving the key starts the first pull synchronization.
5. Check **General** or **Synchronization** to confirm that the first pull succeeded.

### 4. Choose your synchronization setup

**Pull synchronization is the standard connection mechanism.** It runs when you save the API key, when you start it manually in the plugin, and every 45 minutes through the scheduled command from step 2.

For more immediate updates, you can **optionally configure push synchronization** in Settings. The platform then sends authenticated updates to `POST /veratag/v1/push-api/receive`. This endpoint must be reachable from the platform. Push does not need the cron job, and the scheduled pull then acts as a regular catch-up.

<details>
<summary><strong>Push returns 401 Unauthorized? The <code>Authorization</code> header must reach PHP</strong></summary>

The platform authenticates each push with `Authorization: Bearer <secret>`. Many CGI and FastCGI setups, and some reverse proxies, do not pass that header on to PHP. Craft then sees no credential and rejects the push. On Apache, add one of the following to the `.htaccess` or the virtual host, then check that a push succeeds:

```apache
RewriteEngine On
RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]
```

or

```apache
SetEnvIf Authorization "(.+)" HTTP_AUTHORIZATION=$1
```

On PHP-FPM or CGI, `CGIPassAuth On` is the usual equivalent. With PHP-FPM behind nginx, pass `fastcgi_param HTTP_AUTHORIZATION $http_authorization;`.

</details>

### 5. Configure disclosure language

Under **Settings → Visitor Disclosure Language**, choose how the disclosure language is selected:

- **Site-preferred:** Use the language of the Craft site serving the page.
- **Visitor-preferred:** Consider the visitor's preferred browser language and the configured fallback.

A disclosure is served in a language only when the relevant disclosure configuration contains the necessary texts in that language.

### 6. Review the result

Use the **Content** page to review synchronized content and disclosure state. The plugin adds the applicable disclosure data to the requested page, and its renderer script draws the disclosures for visitors. If a disclosed page shows nothing, check the render-script status on the **Content** page and that the template outputs `head()` and `endBody()`.

![Example of a vera[tag] disclosure displayed on a Craft CMS site](docs/images/craft-frontend.png)

---

## How it works

The Craft CMS plugin connects your website to the matching vera[tag] channel. Disclosure information is managed in the vera[tag] platform, synchronized into Craft, and used to render the relevant disclosures for website visitors.

```mermaid
flowchart TD
    A["vera[tag] platform<br/>Channel & disclosure configuration"]
    B["Scheduled pull<br/>Craft → vera[tag]"]
    C["Optional authenticated push<br/>vera[tag] → Craft"]
    D["Craft plugin<br/>Local disclosure storage"]
    E["Page request<br/>Match content & language"]
    F["Frontend renderer<br/>Visitor-facing disclosures"]

    A --> B
    A --> C
    B --> D
    C --> D
    D --> E
    E --> F

    classDef platform fill:#002255,color:#fff,stroke:#002255;
    classDef process fill:#F0F6FF,color:#002255,stroke:#99C2FF;
    classDef output fill:#0066FF,color:#fff,stroke:#0066FF;
    class A platform;
    class B,C,D,E process;
    class F output;
```

**Behind the scenes:**

1. **Connect** — An administrator configures domain verification and the channel API key.
2. **Synchronize** — The console command periodically fetches disclosure data; an optional authenticated push endpoint accepts platform-originated changes.
3. **Store** — The plugin keeps disclosure and synchronization records in its own database tables. A failed pull leaves the previous data in place.
4. **Resolve** — On a page request, the plugin selects the applicable disclosure data and determines the language according to the configured mode.
5. **Render** — It adds the data to the page and serves the cached renderer script from your own site.

**Caching:** if you use full-page caching or a CDN, cached pages can keep showing earlier disclosures until the cache expires or is cleared. In visitor-preferred mode, make sure a cache does not serve one visitor's language to another.

For further implementation detail, inspect [`src/php/Sync/`](src/php/Sync/), [`src/php/Frontend/`](src/php/Frontend/) and [`src/php/Persistence/`](src/php/Persistence/).

---

## Built for transparency

This repository contains the **readable PHP implementation**, the **React/TypeScript admin UI source**, the **public release builder**, and a **version-locked npm dependency graph**.

| What you can inspect | Where |
| :-- | :-- |
| Plugin bootstrap, routes and permissions | [`src/php/Plugin.php`](src/php/Plugin.php) |
| Control-panel pages and their API | [`src/php/Admin/`](src/php/Admin/) |
| Pull, renderer synchronization and backend client | [`src/php/Sync/`](src/php/Sync/) · [`src/php/console/`](src/php/console/) |
| Push receiver and configuration | [`src/php/Push/`](src/php/Push/) |
| Page delivery, verification file and reset | [`src/php/Frontend/`](src/php/Frontend/) · [`src/php/Verification/`](src/php/Verification/) · [`src/php/Reset/`](src/php/Reset/) |
| Persistence and database schema | [`src/php/Persistence/`](src/php/Persistence/) |
| React admin UI and styles | [`src/ui/admin/`](src/ui/admin/) |
| Public, standalone ZIP builder | [`scripts/build-zip-release.mjs`](scripts/build-zip-release.mjs) |
| Third-party dependencies and licenses | [`package-lock.json`](package-lock.json) · [`THIRD_PARTY_NOTICES.txt`](THIRD_PARTY_NOTICES.txt) |

### Security and service boundaries

- The plugin communicates only with the configured vera[tag] backend, over **HTTPS** and without following redirects.
- The pull API key and the push secret are **encrypted at rest** with your Craft security key. Keep that key private and stable.
- The control panel requires a Craft admin with the **Manage vera[tag]** permission, and Craft's CSRF protection applies to changes.
- The push receiver accepts requests only while push is enabled, and checks a separate secret.
- The plugin serves a **publicly reachable verification file** so the platform can verify continued site control.
- Renderer scripts are downloaded by the plugin, stored in Craft's private storage, and served through a route that only allows renderers the current data requires.
- Disclosure data added to a page is public to its visitors; credentials are never added.
- An active connection requires the external vera[tag] service. It is **not** a standalone disclosure-management platform.

> **Handling credentials:** Never put real API keys, push secrets, verification tokens, your security key, or personal information in screenshots, GitHub issues, pull requests, or example configuration files.

For precise request behavior and data handling, consult the relevant PHP classes. Before deploying, also review the applicable vera[tag] service terms and privacy documentation provided by Kladero GmbH.

---

## Build from source

Want to verify the public source or create your own installable ZIP? The repository includes everything needed for the **public release build**.

### Prerequisites

- **Node.js 22.13 or newer in the 22 series, or 24 or newer**, with npm
- An internet connection for the initial npm dependency installation

The ZIP build needs no Composer and no PHP, and the installed plugin does not need Node.js.

### Build commands

```bash
# Install the exact dependencies from package-lock.json
npm ci

# Optional: lint the React/TypeScript admin UI
npm run lint:ui

# Compile the admin UI and create the installable ZIP
npm run zip:release
```

**Output**

```text
dist/
└── veratag-craft-plugin-<version>.zip
```

The command runs the TypeScript/Vite UI build and then the standalone ZIP packager at [`scripts/build-zip-release.mjs`](scripts/build-zip-release.mjs).

<details>
<summary><strong>What's inside the generated ZIP?</strong></summary>

```text
composer.json                    # Composer package kladero/veratag-craft-plugin
src/php/                         # PHP implementation
assets/                          # Compiled admin UI and brand assets
LICENSE
TRADEMARKS.md
THIRD_PARTY_NOTICES.txt
```

The plugin handle is `veratag`, and the version comes from `package.json`.

</details>

<details>
<summary><strong>How reproducible is the release build?</strong></summary>

- `npm ci` installs dependency versions locked in `package-lock.json`.
- Vite output can vary with the Node/npm version, operating system, or toolchain environment. Match the original build environment when comparing release hashes.
- The checked-in compiled admin assets are reference outputs; `npm run zip:release` rebuilds them from the included source.

</details>

### Repository map

```text
.
├── assets/                      # Static assets + compiled admin UI
├── docs/                        # Changelog and README images
├── scripts/
│   └── build-zip-release.mjs    # Standalone public release builder
├── src/
│   ├── php/                     # Plugin implementation (PHP, PSR-4 classes)
│   │   ├── Admin/
│   │   ├── Config/
│   │   ├── Core/
│   │   ├── Frontend/
│   │   ├── Persistence/
│   │   ├── Push/
│   │   ├── Reset/
│   │   ├── Sync/
│   │   ├── Verification/
│   │   └── console/
│   └── ui/admin/                # React + TypeScript + Vite
├── composer.json                # Composer package definition
├── package.json                 # Build scripts and plugin version
├── package-lock.json            # Locked npm dependency graph
├── LICENSE
├── TRADEMARKS.md
└── THIRD_PARTY_NOTICES.txt
```

---

## FAQ

<details>
<summary><strong>Is a vera[tag] account required?</strong></summary>

Yes. The plugin connects a Craft installation to a channel on the external vera[tag] platform. You need the relevant channel and API key to synchronize disclosures.

</details>

<details>
<summary><strong>Do I need to enable push synchronization?</strong></summary>

No. Pull synchronization runs independently. Push synchronization is an optional mechanism for receiving platform changes more directly.

</details>

<details>
<summary><strong>Do disclosures update automatically?</strong></summary>

Yes, once the cron entry exists. The command checks what is due and pulls every 45 minutes. Without cron there is no scheduled pull. Push updates arrive without cron, once push is enabled and configured.

</details>

<details>
<summary><strong>Does the plugin change my entries?</strong></summary>

No. It keeps its own data in separate tables and adds disclosure markup to the rendered page only.

</details>

<details>
<summary><strong>Does it work with headless or JSON responses?</strong></summary>

No. Disclosures are added to HTML pages rendered by Craft templates. JSON responses are left unchanged.

</details>

<details>
<summary><strong>How do I disconnect?</strong></summary>

**Settings → Remove plugin connection** deletes the locally stored disclosures, keys, verification token and renderer scripts, and asks the platform to remove the push configuration. If the platform does not confirm that removal, the plugin tells you. Other data on the vera[tag] platform is not deleted.

</details>

<details>
<summary><strong>What happens if my plugin version is no longer supported?</strong></summary>

The admin UI includes a compatibility check against the vera[tag] backend. When the backend reports an unsupported version, the plugin shows an update-required screen instead of opening the normal admin pages.

</details>

---

## Contributing and reporting issues

Source transparency is an important part of vera[tag]. You can inspect the implementation, reproduce the release build, and use this repository to discuss code-level issues or potential improvements. Please [open an issue](https://github.com/kladero-official/veratag-craft-plugin/issues) for bug reports. See [`docs/CHANGELOG.md`](docs/CHANGELOG.md) for release notes.

For a useful report, include your Craft CMS and PHP versions, the vera[tag] plugin version, the affected control-panel page or feature, and steps to reproduce the problem. **Redact all credentials and personal data.**

**Security issues:** Please report suspected vulnerabilities privately to Kladero GmbH through the [official company website](https://kladero.com), rather than publicly disclosing exploit details in an issue.

## Licensing and trademarks

The Craft CMS plugin is published under the **GNU General Public License, version 2 or later**. See [`LICENSE`](LICENSE) for the complete license text.

Additional details:

- [`THIRD_PARTY_NOTICES.txt`](THIRD_PARTY_NOTICES.txt) lists relevant third-party components and their licenses.
- [`TRADEMARKS.md`](TRADEMARKS.md) explains the trademark and branding status of **vera[tag]** and **Kladero**.
- The plugin is an integration with the separately operated vera[tag] service. Publishing the plugin source does not mean that the service itself is part of this repository.

---

<div align="center">
  <img src="docs/images/vera-tag-wordmark.svg" alt="vera[tag]" width="155">
  <p><strong>Content transparency, connected.</strong></p>
  <p>
    Developed and maintained by <a href="https://kladero.com"><strong>Kladero GmbH</strong></a>.<br>
    <a href="https://vera-tag.com">vera-tag.com</a>
  </p>
</div>
