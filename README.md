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

* **punkte**: one point per selected card.
* **bradleyterry**: binary logistic paired-comparison model.
* **thurstone**: binary normal/probit paired-comparison model (Case V).

Select a card directly by clicking, tapping or keyboard activation. Binary
models use P(i preferred to j) = F(theta_i - theta_j) with a ridge penalty
(lambda = 0.5). Scores are mean predicted win probabilities against the
other items in the same set (0–100%, mean 50%), not percentiles or confidence.

New results are versioned (`binary-v1` or `points-binary-v1`) with separate
norm data. Completed legacy sessions retain their scoring method.
Unfinished legacy sessions continue with binary choices; earlier intensity
ratings are reduced to their selected winner for binary scoring.

The overview estimates total time from the actual unique card count and
5 seconds per pair (configurable in inc/config.php). Reading time and
breaks can increase the actual duration.

The comparison sequence is unchanged: all unique pairs are compared once.
The full mode remains available. The overview also offers adaptive
Bradley–Terry modes for sets of 2–150 cards, regardless of the directory:
quick (2n), balanced (5n), detailed (10n), and top 10 (4n), capped at
n(n−1)/2 unique pairs. The initial randomized cycle connects all cards;
afterwards each answer updates a Gaussian-prior BT MAP estimate and a
Laplace covariance (inverse Hessian). The next unused pair maximizes
approximate D-optimal information gain weighted by marginal pair-order
entropy. Top 10 adds a heuristic weight near the estimated cutoff.
These are fixed comparison budgets, not validated precision guarantees.
Scores are MAP mean win probabilities. Approximate marginal rank intervals
and top-10 probabilities use 400 joint Gaussian draws; JSON includes these.
Separate mode-specific sessions and norm keys preserve complete rankings.
No joint rank entropy or accuracy-based stopping guarantee is implemented.
Run php tests/adaptive_test.php for adaptive regression checks.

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

The diagnostic username is `debug`. The plaintext `$ADMIN_PASSWORD`
in `settings.php.bak` contains the public development default `startt`.
A server-local `settings.php` may override it, or set
`RANKIFY_DEBUG_PASSWORD` in the environment (highest priority).
For a public deployment, replace the known default with a unique strong
password in the untracked local configuration; the public template is
not secure authentication by itself. A local empty password disables
diagnostics. An optional exact client IP allowlist is configured with
`RANKIFY_DEBUG_ALLOWED_IPS` (comma-separated); an invalid nonempty list
denies access. HTTPS is required. No URL passwords or arbitrary
forwarded IP/HTTPS headers are accepted. Authentication errors return
401; disabled configuration returns 503; HTTPS/IP restrictions return
403 with a reason. If PHP-FPM does not receive Authorization, configure
the hosting webserver to pass the header through.

The page refreshes every three seconds, checks PHP, extensions, SQLite,
directories and CSV sets, and shows the latest 100 technical events.
Telemetry begins only when diagnostics are enabled. It excludes user
identifiers, request parameters, credentials, raw PHP messages and traces.
The diagnostics file is bounded to approximately 1 MiB, with locked writes.
For full error messages, consult the hosting provider's protected PHP log.
Set the local $ADMIN_PASSWORD to an empty string and remove any environment password override to disable access and collection.

Apache 2.4 access rules protect data, logs and internal configuration.
Verify that .htaccess overrides are enabled and honored by the hosting
configuration (including any nginx front end). The PHP development server
does not honor .htaccess; use it only in a local trusted environment.
Run `php tests/stability_test.php` for input validation regression checks.

## License
This project is released under the MIT License. See `LICENSE` for details.

Fonts are licensed separately under the DejaVu Fonts License. See
`assets/fonts/LICENSE-DejaVu.txt` for the full text.
