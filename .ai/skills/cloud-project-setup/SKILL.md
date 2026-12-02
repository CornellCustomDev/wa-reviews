---
name: cloud-project-setup
description: "Puts a Cornell Custom Development Laravel project on Laravel Cloud, or adds an environment to one, following the team's standard and using the laravel-cloud MCP server. Use when deploying a project to Laravel Cloud for the first time or adding an environment such as staging. Not for routine deploys or debugging."
---

# Cloud Project Setup

The `laravel-cloud` MCP server does the work and documents itself: its tool descriptions cover every parameter, and its guides (`get-skill`) cover how Cloud behaves. Read `prepare-laravel-application`, `add-environment`, `environment-variables` and `deploy-application` before starting. This skill adds only what those don't know: the team's standard, and the few places where the tools behave differently than you'd expect.

## The team's standard

Every item is a default the project can change. Record what the project ends up with in `cloud-manifest.json` (start from [templates/cloud-manifest.json](templates/cloud-manifest.json)). The manifest holds names only, never a secret or variable value.

| Environment | Branch | Push to deploy | Database schema | Vanity domain |
| --- | --- | --- | --- | --- |
| `production` | `main` | off (deployed by hand) | `production` | `{app}-prod` |
| `staging` | `main` | on | `dev` | `{app}-staging` |

- **Region and runtime:** `us-east-2`, PHP 8.5, Node 24. Check the lock file first with `composer check-platform-reqs --lock --no-dev` under a PHP 8.5 binary; if a package fails, name it to the user and offer the newest version the lock file allows.
- **Compute:** one `flex-512mb` App instance, hibernation on, scheduler on, and a single health check: readiness on `/up`.
- **Deploy command:** `php artisan migrate --force`.
- **Database:** one `laravel_mysql` cluster per application (`mysql-flex-512mb`, named after the app with underscores), private, with schemas `production` and `dev`. Non-production environments share `dev`.
- **Queue:** a managed queue named `default`, size `mq.flex.256mb`, scaling from 0 to 3 workers. Skip it only when the app never queues work.
- **Storage**, only when the app stores files: per environment, a public bucket `{app}-{environment}-public` attached as disk `public`, and a private bucket `{app}-{environment}-private` attached as disk `private` and made the default. Each bucket has one read-write key named `{bucket}-app`.
- **Previews:** off unless the user asks. The organization's plan allows one preview automation across all applications, so check it is free. When used, it targets `staging` and is recorded as a `preview` block in that manifest entry.

### Build command

The build steps live in the repository as `scripts/cloud-build.sh` (copy from [templates/cloud-build.sh](templates/cloud-build.sh)). Each environment's build command exports the secrets the script reads, then runs it:

```shell
export FLUX_USERNAME FLUX_LICENSE_KEY GH_TOKEN
sh scripts/cloud-build.sh
```

The script must be on the deployed branch before the first deploy.

### Secrets and variables

Secrets belong to the organization and are shared between projects, so reuse one before creating another. The user creates a new secret in the dashboard, with a note naming the projects that use it. Never ask for a secret value in chat.

| Secret | Link when |
| --- | --- |
| `GH_TOKEN` | `composer.json` has a private GitHub `vcs` repository (CDS, laravel-cu-auth, laravel-ldap) |
| `FLUX_USERNAME`, `FLUX_LICENSE_KEY` | the project requires `livewire/flux-pro` |
| app-specific | the app needs it |

A secret named for the key the app reads needs no variable. When the names differ, add a variable that references the secret, such as `LDAP_PASS=${WA_REVIEWS_LDAP_PASS}`; the build script makes such references resolve. Never add a variable with the same name as a linked secret, because the variable wins and the app gets the literal `${...}` text.

| Variables | Include when |
| --- | --- |
| `APP_NAME`, `APP_URL` (the vanity domain), `SESSION_DRIVER=database` (the cookie default is too small for a SAML session) | always |
| `APP_ENV`, `APP_DEBUG` | every environment except `production` |
| `MAIL_*` | the app sends mail |
| `SAML_IDP_BASEURL`, `SAML_METADATA_URL_CORNELL`, `SAML_METADATA_URL_WEILL` | the project uses `laravel-cu-auth` |
| app-specific variables, named by the user | per project |

Cloud generates each environment's `APP_KEY`. Never set or copy it.

### Stable SAML keys

`cu-auth:generate-keys` runs on every build. It keeps the service provider key pair that is already on the default disk and creates one only when there is none. A new pair breaks login for an environment registered with an IdP, so the default disk must persist between deploys:

- A project that uses `laravel-cu-auth` needs the private bucket attached as the default disk, even when the app stores no other files. The keys are kept there under `keys/`.
- This needs `laravel-cu-auth` 2.0.1 or later. Earlier versions keep the keys on the instance's own disk, which is rebuilt on every deploy.
- Register the service provider with the IdP after the first deploy that has the bucket attached, since that deploy creates the key pair.

## Putting a new project on Cloud

Skip this section when the application already exists on Cloud and you are only adding an environment.

1. **Read the project** (`composer.json`, `config/`, `app/`) to see which optional parts apply, ask the user which app-specific variables it needs, and **read the organization** (`list-applications`, `list-databases`, `list-buckets`) to see what exists.
2. **Agree the shape with the user.** List every default above that you intend to use, plus the secrets to reuse or create, and get their go-ahead before creating anything. Resources cost money.
3. **Get the files onto the deployed branch:** `scripts/cloud-build.sh`, `cloud-manifest.json`, and the Composer packages the MCP's `prepare-laravel-application` guide requires for queues and storage.
4. **Create the shared resources:** the application (its default environment becomes `production`), the database cluster and its two schemas, and the buckets. These steps have not yet been run through the MCP by the team, so check each result.
5. **Configure each environment** as below, `production` last. `production` already exists as the application's default environment, so rename it if needed and start at step 2; only the others need `create-environment`.

## Adding an environment

Settings come from the environment's entry in `cloud-manifest.json`. When the user asks for one "like" an existing environment, that environment's live settings win over the standard: read them with `list-environments` (include `instances`, `database`, `bucketKeys`, which gives key ids, disk names and the default disk) and its variables with `get-environment`. The secrets to link are the ones the manifest lists for it, since Cloud won't report them (see below). Outside `production` and `staging`, the vanity domain is `{app}-{environment}`.

Before starting, confirm the branch and its build script are on GitHub: `git ls-remote origin {branch}` and `git show origin/{branch}:scripts/cloud-build.sh`.

One environment takes these calls and a single deploy:

1. `create-environment` with the name and branch. Skip this when the environment already exists.
2. `update-environment`, in one call: build command, deploy command, PHP and Node versions, push to deploy, the database schema, and every bucket in `filesystem_keys`.
3. `update-vanity-domain`. It can change only once every 30 minutes.
4. `link-secrets`.
5. `set-environment-variables`, all in one call. `APP_ENV` is the environment's name, or `staging` for any other non-production environment; never `testing`.
6. `update-instance` on the App instance: scheduler on, and `probes` set to the readiness check alone.
7. `create-instance` for the managed queue: `type: managed_queue`, `scaling_type: custom`, `min_replicas: 0`, `max_replicas: 3`, and `background_processes: [{"type": "worker", "processes": 1}]`.
8. `create-deployment`. There is no need to wait for the queue to finish creating. A deploy takes about 80 seconds: wait for the site's `/up` to return 200, then confirm with `get-deployment`.

Finish by checking from inside the app with `run-command` and `php artisan tinker --execute`: the PHP version, that the queue connection is `cloud`, the database name, the default disk, that each disk lists, and that each secret-backed config value is set and contains no `${`. Find those config keys by searching `config/` and the app for the secret's name. Print lengths, never values.

Then add the environment to `cloud-manifest.json`.

### What the tools don't tell you

- `create-environment` ignores `build_command`. A new environment has the newest PHP, Cloud's own build command and the migrate command commented out until step 2 sets them.
- A new App instance has the scheduler off and both a startup and a readiness check. `probes` replaces all checks.
- A new environment has error monitoring on. Use `disable-error-monitoring` to match an environment that has it off.
- Leave `visibility_timeout` and `shutdown_timeout` off the managed queue. The organization isn't entitled to set them and the call fails.
- `get-environment` with `show_sensitive` returns every variable, including `APP_KEY`. Tell the user before reading another environment's values this way.
- `list-secrets` may be refused for lack of permission, and `link-secrets` then reports no linked secrets even when it worked. Take the secret names from the manifest, get their ids as described below, and confirm them from inside the app.
- A session's tool list is fixed when it starts. After the user changes what the MCP connection may do, such as allowing deletions, start a new session.

## Where the CLI is still used

The Cloud CLI is a second thing to authorize and keep configured, so it is used only here. If a later change removes the reason, remove the entry.

| Task | Why | What would remove it |
| --- | --- | --- |
| Getting secret ids when `list-secrets` is refused (`cloud secret:list --json -n`) | The MCP connection lacks permission to view secrets | Granting it that permission |
| Loading existing data into a schema ([reference/loading-data.md](reference/loading-data.md)) | The MCP returns database credentials into the conversation; the CLI writes them to a file | Nothing planned; imports are rare |
