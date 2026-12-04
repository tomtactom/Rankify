# Rankify

Rankify is a PHP-based web tool that helps you prioritize options through pairwise comparisons.
Users rank items from predefined card sets. The application calculates scores using different
models (e.g. Thurstone, Bradley–Terry) and presents an ordered list of your preferences.

## Features
* Simple pairwise comparison interface
* Multiple statistical models
* Profile page showing your last results
* Export results as APA text, JSON, PNG or PDF

## Scoring and card sets

Place a UTF-8 semicolon-delimited CSV (`id;title;subtitle`) in one of
`data/punkte/`, `data/bradleyterry/`, or `data/thurstone/`.
The directory selects the actual scoring method:

* **punkte**: the original 2/1/0 point rule.
* **bradleyterry**: ordinal logistic paired-comparison model.
* **thurstone**: ordinal normal/probit paired-comparison model (Case V link).

The ordinal models use all four response categories with fixed symmetric
cutpoints -1, 0, +1 and a ridge penalty (lambda = 0.5). These are explicit
modeling choices, not empirically calibrated thresholds. Scores are the
mean estimated probability of preferring an item to another item in the
same set, expressed as 0-100%. The mean is 50%; this is not a percentile,
confidence interval, or absolute preference score. Regularization keeps
estimates finite even with undefeated items or sparse comparisons.

New ordinal results are versioned (`ordinal-v1`) in JSON and history.
Norm data for these models is isolated from previously stored point scores
using an internal versioned storage key. Old point-based history and norm
data remains intact. Existing demo data uses the legacy storage key and
does not contribute to the new ordinal norms. Completed sessions with raw
comparisons can be recalculated by reopening their results page.

The comparison sequence is unchanged: all unique pairs are compared once.
Adaptive pair selection and uncertainty estimates are not implemented by
this scoring fix.

Run the standalone regression checks with:

```sh
php tests/ranking_test.php
```

## Installation
1. Clone the repository.
2. Ensure PHP 8+ is installed.
3. Run a local server with `php -S localhost:8000` in the project directory.
4. Open `http://localhost:8000` in your browser.

The application uses a local SQLite database (`data/rankify.sqlite`) to store
anonymous results and demographic information. The database is created
automatically on first run.

### Maintenance
Confirmation links generated through the contact form are stored in `data/contact`.
Run `php scripts/cleanup_tokens.php` periodically (e.g. daily via cron) to remove
expired tokens.

### Demo data
Try it out: https://rankify.tomaschmann.de
To test the normative tables without collecting real responses you can
generate example results:

```bash
php scripts/generate_demo_data.php
```

This populates `data/rankify.sqlite` with random scores for every card set so
that the norm tables become visible. Make sure the PHP CLI is available and the
`pdo_sqlite` extension is installed.

Demo generation is CLI-only. Do not expose this script over HTTP.

## Live diagnostics (administrator only)

`/debug-info.php` is disabled by default (HTTP 404). Set a strong
environment variable `RANKIFY_DEBUG_PASSWORD` of at least 16 characters
in the PHP/webserver configuration (e.g. Plesk PHP-FPM pool environment).
Restart/reload PHP as required. Open the HTTPS endpoint and authenticate
with username `debug` and that password. No URL tokens are supported.
Do not place the password in Git or a publicly served configuration file.
If PHP runs behind a TLS proxy, configure trusted HTTPS forwarding at
the server level; the endpoint does not trust arbitrary forwarded headers.

The page refreshes every three seconds, checks PHP, extensions, SQLite,
directories and CSV sets, and shows the latest 100 technical events.
Telemetry begins only when diagnostics are enabled. It excludes user
identifiers, request parameters, credentials, raw PHP messages and traces.
The diagnostics file is bounded to approximately 1 MiB, with locked writes.
For full error messages, consult the hosting provider's protected PHP log.
Remove the environment variable to disable access and collection again.

Apache 2.4 access rules protect data, logs and internal configuration.
Verify that .htaccess overrides are enabled and honored by the hosting
configuration (including any nginx front end). The PHP development server
does not honor .htaccess; use it only in a local trusted environment.
Run `php tests/stability_test.php` for input validation regression checks.

## License
This project is released under the MIT License. See `LICENSE` for details.

Fonts are licensed separately under the DejaVu Fonts License. See
`assets/fonts/LICENSE-DejaVu.txt` for the full text.
