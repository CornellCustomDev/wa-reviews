# Loading existing data

To start an environment from an existing database, such as the local development site's, dump it and import it into the Cloud schema before the first deploy. This uses the Cloud CLI, so database credentials go to a file and never into the conversation.

The CLI needs PHP 8.4 or later. In a project pinned to an older PHP, run it with a newer binary, for example `"$HOME/Library/Application Support/Flock/php/8.5/bin/php" ~/.composer/vendor/laravel/cloud-cli/builds/cloud <command>`.

- Keep the dump and any credentials file inside the project, in a folder Git ignores (check with `git check-ignore`), for example `storage/cloud-import/`. Never commit them, and delete both when the import is done. The dump holds real data.
- The cluster is private, so the import needs public access for its duration. Ask the user first, turn it on with `cloud database-cluster:update {cluster} --is-public=true --json -n --force`, wait for the cluster to be `available`, import, then turn it off and confirm `is_public` is false.
- Get the connection details with `cloud database-cluster:get {cluster} --json -n --show-sensitive`, written straight to a client options file with mode 600. Never print the password.
- A dump from MariaDB (Flock's default) starts with a `/*M!999999\- enable the sandbox mode */` line that MySQL rejects; delete it. Check that the tables use a collation MySQL 8.4 has, such as `utf8mb4_unicode_ci`, not MariaDB's `uca1400` ones.
- Laravel MySQL clusters use `mysql_native_password`, which the MySQL 9 client can't load. Use the MariaDB client (`mariadb` with the `ssl` option) for both the import and checks.
- Run the import in a visible Terminal tab, then compare table and row counts with the source.
