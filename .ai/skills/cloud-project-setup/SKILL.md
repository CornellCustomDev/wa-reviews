---
name: cloud-project-setup
description: "Sets up or audits a Cornell Custom Development Laravel project's Laravel Cloud deployment against the team's standard: environments, the committed build script, organization secrets, environment variables, database and queue. Use when putting a project on Laravel Cloud for the first time, adding or changing an environment, recording an existing deployment in cloud-manifest.json, or checking a deployment for drift. Not for routine deploys or general CLI use; the deploying-to-cloud skill covers those."
---

# Cloud Project Setup

This skill holds the team's standard shape for a Laravel Cloud deployment and the steps to apply it to a project. It is adaptable: a project picks the parts it needs and records the choice in `cloud-manifest.json`.

Activate `deploying-to-cloud` as well. It owns the CLI rules (flags, `cloud <command> -h` before use, monitoring deploys, confirming destructive commands). This skill only says what to build with it.

## What the skill adds to a project

| File | Purpose |
| --- | --- |
| `scripts/cloud-build.sh` | The build steps, versioned. Copy from [templates/cloud-build.sh](templates/cloud-build.sh). Each environment's build command exports the build secrets and runs it (see Build command). |
| `cloud-manifest.json` | The intended deployment: environments, resources, secret names and variable names. Start from [templates/cloud-manifest.json](templates/cloud-manifest.json). |

The manifest holds names only. Never write a secret or variable value into it, into the skill, or into chat.

## The standard

These are defaults. Every one is a choice the project can drop or change.

**Environments**

| Name | Branch | Push to deploy | Database schema | Extra variables |
| --- | --- | --- | --- | --- |
| `production` | `main` | off (deployed by hand) | `production` | none |
| `staging` | `main` | on | `dev` | `APP_ENV`, `APP_DEBUG` |

- Set up `production` and `staging` together for any site that will go to production. With push to deploy on, `staging` deploys whenever a pull request is merged to `main`.
- A `test` environment is an optional extra, configured like `staging`.
- Region `us-east-2`, so applications can share resources later.
- PHP 8.5, Node 24, one `flex-512mb` App instance, hibernation on. Check that the project's `composer.json` PHP constraint and `composer.lock` allow 8.5; if they don't, raise it with the user.
- Deploy command: `php artisan migrate --force`. Leave it empty when the project has no database.
- Vanity domains follow `{app}-prod`, `{app}-staging` and, when used, `{app}-test`.

**Build command**: Cloud lets the build command itself read the environment's variables and secrets, but not the scripts it runs, so the command exports what `scripts/cloud-build.sh` needs before calling it:

```shell
export FLUX_USERNAME FLUX_LICENSE_KEY GH_TOKEN
sh scripts/cloud-build.sh
```

Without the `export`, the script sees empty values, skips Composer authentication and the private-package install fails. Exporting a name the environment doesn't have is harmless. Only values the shell script itself reads need exporting: the Artisan commands it runs get the environment's variables from the `.env` file Cloud writes into the build. A project with stable SAML keys adds one more line (see SAML keys).

**SAML keys**: `cu-auth:generate-keys` creates a new service-provider key pair on every clean build, and the SP certificate is part of the metadata registered with the IdP, so a rebuild can break login. For any environment registered with an IdP, keep the keys stable:

1. Generate the pair once (`php artisan cu-auth:generate-keys` locally, in a scratch checkout) and have the user store each file's contents, base64-encoded (`base64 < storage/app/keys/sp_key.pem`), as organization secrets named for the app, `{APP}_SAML_SP_KEY` and `{APP}_SAML_SP_CERT`. The private key is a secret value: the user creates the secrets themselves, never through chat.
2. Attach both secrets to the environment and add this line to its build command, before the script runs. It both renames the app's secrets to the names the script reads and exports them, so they don't also go in the first `export` line:

   ```shell
   export SAML_SP_KEY="$MY_APP_SAML_SP_KEY" SAML_SP_CERT="$MY_APP_SAML_SP_CERT"
   ```

3. The build script writes them to `storage/app/keys` before `cu-auth:generate-keys`, which then keeps them and only downloads the IdP settings.

Use one pair per application unless the user wants separate keys per environment. Without the secrets the script falls back to generating a new pair on each build, which is only acceptable for an environment that isn't registered with an IdP.

**Database**: one `laravel_mysql` cluster per application (`mysql-flex-512mb`, named after the app with underscores) with two schemas, `production` and `dev`. Non-production environments share `dev`. Cloud injects the `DB_*` variables, so don't set them.

**Queue**: a managed queue on every environment by default. The user can opt out, for example when the app will never queue work. The queue needs `aws/aws-sdk-php`, which a project won't have at the start: with the user's approval, run `composer require aws/aws-sdk-php` and get `composer.json` and `composer.lock` onto the deployed branch before the first deploy. Skip the package when the user opts out of the queue.

**Preview environments**: optional, and off unless the user asks. The organization's plan allows one preview automation across all applications, so check with the user that it is free before planning one. When used, the automation targets `staging`, so a pull request against `main` gets its own environment.

| Setting | Default |
| --- | --- |
| Auto-deploy on creation | on |
| Delete on merge or close | on |
| Compute | create new and scale to zero |
| Database | share with the target environment (the `dev` schema) |
| Queue | Cloud gives each preview its own managed queue when `staging` has one |
| Variables | the same keys as `staging`, except `APP_KEY`, which Cloud generates |
| Secrets | the same secrets as `staging`, linked in the automation |

- A preview does not inherit variables or secrets from `staging`. The automation holds its own complete set, so every `staging` variable and linked secret has to be entered there again.
- A shared database means a preview's migrations and data changes land in `dev` and stay after the preview is deleted. Offer "create new and scale to zero" when a branch changes the schema.
- The Cloud CLI has no commands for preview automations. The user sets one up in the dashboard under the `staging` environment's Settings > Preview environments; give them the settings and the variable and secret names from the manifest.
- Record the automation under `preview` in the `staging` entry of the manifest. Leave the block out when previews aren't used.

**Object storage**: only when the app stores files. It needs `league/flysystem-aws-s3-v3`.

**Organization secrets**

| Secret | Attach when |
| --- | --- |
| `GH_TOKEN` | `composer.json` has a private GitHub `vcs` repository (CDS, laravel-cu-auth, laravel-ldap) |
| `FLUX_USERNAME`, `FLUX_LICENSE_KEY` | the project requires `livewire/flux-pro` |
| `{APP}_SAML_SP_KEY`, `{APP}_SAML_SP_CERT` | the project requires `cornell-custom-dev/laravel-cu-auth` and the environment is registered with an IdP |
| `MAILTRAP_USERNAME_*`, `MAILTRAP_PASSWORD_*` | an environment sends mail to Mailtrap |
| app-specific (for example `CANVAS_TOKEN_TESTING`) | the app needs it |

Secrets are shared across the organization, so reuse an existing one before creating another. List them with `cloud secret:list --json -n`. Give a new secret a `notes` value naming the projects that use it.

A secret reaches the app through a variable that references it by name, for example `MAIL_PASSWORD=${MAILTRAP_PASSWORD_ELW234}`. The build secrets need no variable: the build command exports them for `scripts/cloud-build.sh`.

**Variables**

| Group | Keys | Include when |
| --- | --- | --- |
| Core | `APP_KEY`, `APP_NAME`, `SESSION_DRIVER` | always |
| Non-production | `APP_ENV`, `APP_DEBUG` | every environment except `production` |
| Mail | `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | the app sends mail |
| SSO | `SAML_IDP_BASEURL`, `SAML_METADATA_URL_CORNELL`, `SAML_METADATA_URL_WEILL`, and optionally `SAML_IDP_SELECTION`, `SAML_IDP_SELECTION_VIEW` | the project requires `cornell-custom-dev/laravel-cu-auth` |
| App-specific | whatever `.env.example` lists beyond the groups above | per project |

Cloud is expected to give each new environment its own `APP_KEY`. After creating an environment, check that the key is among its variables, and don't set or replace it when it is.

## Setting up a project

1. **Read the project.** From `composer.json`, `.env.example`, `config/` and `app/Jobs`, work out which optional parts apply: private repositories, Flux Pro, cu-auth, mail, queued jobs, file storage, a database.
2. **Read the organization.** Run `cloud application:list --json -n` and `cloud secret:list --json -n` to see whether the application already exists and which secrets can be reused.
3. **Settle the shape with the user.** Propose a shape from steps 1 and 2. For a new site, list every default you intend to use and get the user's confirmation of each, even when nothing departs from the standard:
   - environments: `production` with `staging` (recommended for a production site), one of them alone, or with `test` added
   - PHP 8.5 and region `us-east-2`
   - managed queue (default) or none
   - database or none, and which schema each environment uses
   - object storage, custom domain
   - preview environments off `staging` (off by default)
   - which secrets to reuse, and which new ones are needed
4. **Write the files.** If the queue is in, add `aws/aws-sdk-php` (see Queue above). Add `scripts/cloud-build.sh` and `cloud-manifest.json`. In the manifest, replace the template's placeholders: `my-app` (and `my_app` for the database cluster) with the application's name, and `my-organization` with the organization's slug from `cloud application:list --json -n`. Then make the manifest match what this project will actually have, per environment: `secrets` lists exactly the secrets to attach (drop `GH_TOKEN` or the Flux pair when they don't apply; add `{APP}_SAML_SP_KEY` and `{APP}_SAML_SP_CERT` for a cu-auth project with stable keys, in the `preview` block too), `buildCommand` gains the SAML export line in that case, `variables` lists the keys from the Variables table, and the `preview` block is removed unless the user chose previews. The build script must be on the deployed branch before an environment's build command points at it.
5. **Show the plan.** List the Cloud resources you will create and the settings you will change, then wait for the user's go-ahead. Creating resources costs money.
6. **Build it**, in this order: application, environments, database cluster and schemas, instances and queue, secret attachments, variables, build and deploy commands.
7. **Have the user enter values.** For every variable or new secret whose value you don't have, give the user the command to run or point them to the dashboard. Don't ask for secret values in chat. Only if an environment has no `APP_KEY`, have the user generate one with `php artisan key:generate --show` and set it.
8. **Deploy and monitor** the first environment, then verify its URL. Do `production` last.

## Recording an existing deployment

When a project is already on Cloud but has no manifest, read its live state (`cloud application:list`, `environment:get`, `environment-secret:list`, `instance:list`, `database-cluster:list`, all with `--json -n`) and write `cloud-manifest.json` to match. Point out anything that differs between environments and ask whether it's intended before recording it.

## Auditing

Compare the manifest to the live state and report differences. Don't fix anything until the user picks what to fix.

Check, per environment:

- build command, deploy command, PHP and Node versions, branch, push to deploy, hibernation
- attached secrets against `secrets`
- variable keys against `variables` (values are masked, so only keys can be compared)
- database schema, instances and queue
- the preview automation against `preview`, by asking the user to read its settings from the dashboard
- every key in `.env.example` that production needs is in `variables`

Then compare the project's `scripts/cloud-build.sh` to [templates/cloud-build.sh](templates/cloud-build.sh) and report differences, since a local change may be deliberate.

Redeploy an environment after changing its secrets, variables or resources.

## Copying this skill to another project

Copy the whole `cloud-project-setup` folder into the project's `.claude/skills/`. The project also needs the `deploying-to-cloud` skill and the Cloud CLI (`composer require --dev laravel/cloud-cli`, or a global install).

When the standard changes, update this file and the templates in one project and copy the folder to the others.
