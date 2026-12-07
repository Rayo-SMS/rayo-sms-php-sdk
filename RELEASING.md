# Releasing the Rayo SMS PHP SDK

This guide is for maintainers. The SDK is published on [Packagist](https://packagist.org/packages/rayo-sms/rayo-sms-php-sdk),
the package repository Composer reads, so that `composer require rayo-sms/rayo-sms-php-sdk` works without extra setup.

Packagist stores no copy of the code: it indexes this GitHub repository, and every `vX.Y.Z` tag becomes a version
that Composer installs from GitHub's zip of the tag. `.gitattributes` keeps the tests and development files out of
that zip. `composer.json` has no `version` field: the tag is the version.

## One-time setup

1. Sign in to [packagist.org](https://packagist.org/) with **Login with GitHub**, as a maintainer of the `Rayo-SMS`
   GitHub organization. If you already have a Packagist account, connect GitHub to it on
   [your profile](https://packagist.org/profile/edit), then sign out and back in with GitHub so Packagist gets the
   permissions it needs.
2. Give the Packagist GitHub application access to the `Rayo-SMS` organization, in
   [GitHub's authorized OAuth apps](https://github.com/settings/connections/applications/a059f127e1c09c04aa5a). An
   organization that restricts third-party apps has to approve it in its own settings first.
3. [Submit](https://packagist.org/packages/submit) the repository URL `https://github.com/Rayo-SMS/rayo-sms-php-sdk`.
   Packagist reads the name `rayo-sms/rayo-sms-php-sdk` from `composer.json`.
4. Open [your Packagist profile](https://packagist.org/profile/) and check that the package shows no warning that it
   is not automatically synced. If it does, run the [GitHub sync](https://packagist.org/trigger-github-sync/) again.
   With the hook in place, Packagist reads every push and new tag within moments; without it, only once a week.
5. Add the other maintainers to the package on Packagist, so a release does not depend on one account.

If you would rather not give Packagist access to the organization, add the hook by hand in the repository's
**Settings → Webhooks**: Payload URL `https://packagist.org/api/github?username=<packagist-username>`, content type
`application/json`, your Packagist API token (from your profile) as the secret, and only the `push` event.

## Releasing a version

1. Pick the version by [Semantic Versioning](https://semver.org/spec/v2.0.0.html): a major version for a change that
   breaks existing code, a minor version for new features, a patch version for fixes. Pre-releases take an
   `-alphaN`, `-betaN` or `-RCN` suffix, such as `1.1.0-RC1`, which Composer installs only when asked for.
2. Open a pull request that moves the `[Unreleased]` entries of `CHANGELOG.md` into a section for the version, dated
   the day of the release, and updates the links at the bottom:

   ```markdown
   ## [Unreleased]

   ## [1.0.0] - 2026-12-07

   ### Added
   ...

   [Unreleased]: https://github.com/Rayo-SMS/rayo-sms-php-sdk/compare/v1.0.0...HEAD
   [1.0.0]: https://github.com/Rayo-SMS/rayo-sms-php-sdk/releases/tag/v1.0.0
   ```

   For a later version, link it as a comparison with the previous one, e.g.
   `[1.1.0]: https://github.com/Rayo-SMS/rayo-sms-php-sdk/compare/v1.0.0...v1.1.0`.
3. Merge the pull request into `main`.
4. Run the **Release** workflow on `main`, from **Actions → Release → Run workflow**, or with the GitHub CLI:

   ```bash
   gh workflow run release.yml --ref main -f version=1.0.0
   ```

   The workflow:
   - refuses a version that is not `X.Y.Z` (or a pre-release of one), or that is already tagged;
   - refuses a version that is not newer than the latest tag of its major version. A new major version must be newer
     than every tag;
   - refuses a version that has no `## [X.Y.Z] - YYYY-MM-DD` section in `CHANGELOG.md`;
   - runs `composer validate --strict` and the test suite on every supported PHP version;
   - only then tags the commit `vX.Y.Z` and creates the GitHub Release, with the CHANGELOG section as its notes. It
     stops if the tag appeared while the checks ran, for example pushed by hand.

   The version rules are in [`.github/scripts/release-version.php`](.github/scripts/release-version.php).
5. Check that the version is listed on the [Packagist page](https://packagist.org/packages/rayo-sms/rayo-sms-php-sdk).
   If it is not after a few minutes, the hook is not working: press **Update** on the package page and go through
   step 4 of the one-time setup again.

## Fixing an older major version

After `2.0.0` is out, users on `^1.0` can still get a fix such as `1.4.1`:

1. Create a `release/1.x` branch from the latest `v1` tag, if there isn't one yet, and merge the fix into it with a
   pull request.
2. In the same pull request, add the `## [1.4.1] - YYYY-MM-DD` section to its `CHANGELOG.md`. Add the same section to
   `main`'s CHANGELOG as well, so the history there stays complete.
3. Run the Release workflow on that branch:

   ```bash
   gh workflow run release.yml --ref release/1.x -f version=1.4.1
   ```

The workflow runs only on `main` and on `release/*` branches. It makes the same checks, compares `1.4.1` only with the
other `1.x` tags, and doesn't mark its GitHub Release as the latest.

## When a release goes wrong

Do not move or delete a tag once it is published: Composer and Packagist mirrors cache what they have read, so a
moved tag gives different users different code. Release a new patch version with the fix instead.
