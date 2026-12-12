# CI/CD Setup Guide

This document explains how the Continuous Integration and Deployment is configured for this project.

## Overview

The project uses **GitHub Actions** for automated testing, linting, and code coverage reporting. Every push and pull request triggers the CI pipeline.

## Workflow Structure

### File Location
`.github/workflows/php.yml`

### Jobs

The workflow runs one job per PHP version: `PHP 8.4 Test on ubuntu-latest` and `PHP 8.5 Test on ubuntu-latest`.

**Steps:**
- Checkout code
- Setup PHP with Xdebug for coverage
- Validate composer.json and composer.lock
- Cache Composer dependencies
- Install dependencies
- Run `composer lint` (PHP-CS-Fixer, PER-CS 3.0)
- Run `composer cover` (PHPUnit with Clover coverage)
- Upload coverage to Codecov

**When it runs:** On every push and PR to `master`

## Codecov Configuration

### Setup Instructions

1. **Visit [Codecov.io](https://codecov.io/)**
   - Sign in with your GitHub account

2. **Add Repository**
   - Navigate to your organization/account
   - Find and select this repository
   - Click "Setup repo"

3. **Get Token**
   - Copy the repository upload token
   - This is needed for private repositories

4. **Add Secret to GitHub**
   - Go to repository Settings → Secrets and variables → Actions
   - Click "New repository secret"
   - Name: `CODECOV_TOKEN`
   - Paste your token
   - Save

### Codecov Configuration File

**File:** `codecov.yml`

Coverage only includes `src/` (via the `<source>` section of `phpunit.xml`).

**Key Settings:**
```yaml
coverage:
  status:
    project:
      default:
        target: auto
    patch:
      default:
        informational: true
```

## Caching Strategy

### Composer Dependencies

The workflow caches the `vendor/` directory to speed up builds, and skips `composer install` on a cache hit:

```yaml
- name: Cache Composer packages
  id: composer-cache
  uses: actions/cache@v6
  with:
    path: vendor
    key: ${{ runner.os }}-php-${{ matrix.php-versions }}-${{ hashFiles('**/composer.lock') }}
    restore-keys: |
      ${{ runner.os }}-php-${{ matrix.php-versions }}-
```

**Cache Key Components:**
- OS (ubuntu-latest)
- PHP version (8.4 or 8.5)
- composer.lock hash (invalidates when dependencies change)

## Adding PHP Versions

To test against multiple PHP versions:

1. **Update the matrix in php.yml:**

```yaml
strategy:
  matrix:
    php-versions: [ '8.4', '8.5' ]  # Add new versions
```

2. **The single job runs lint and tests for every version**

3. **Test locally first** if possible:
```bash
docker run --rm -v $(pwd):/app -w /app php:8.5-cli composer test
```

4. **Commit and push** to see results

## Coverage Thresholds

### Project-level Coverage
- **Target:** Auto (maintains current level)

### Patch Coverage
- **Informational:** reported, but never fails the check

## Troubleshooting

### Coverage Upload Fails

**Error:** `Error uploading coverage reports`

**Solution:**
1. Verify `CODECOV_TOKEN` is set in GitHub Secrets
2. Check token hasn't expired
3. Ensure token matches the repository

### Cache Not Working

**Error:** Build takes too long, dependencies reinstalled every time

**Solution:**
1. Check `composer.lock` is committed
2. Verify cache key is correct
3. Clear GitHub Actions cache (Settings → Actions → Caches)

### Tests Fail on CI but Pass Locally

**Common causes:**
1. Different PHP versions
2. Missing extensions
3. Environment-specific issues

**Solution:**
1. Check PHP version in workflow matches your local
2. Verify all extensions are listed in workflow
3. Run tests in Docker with same PHP version:
   ```bash
   docker run --rm -v $(pwd):/app -w /app php:8.4-cli composer test
   ```

### Xdebug Not Generating Coverage

**Error:** No coverage data generated

**Solution:**
1. Ensure Xdebug is enabled in setup-php:
   ```yaml
   coverage: xdebug
   ```
2. Verify phpunit.xml has proper coverage configuration
3. Check that source files are included in coverage

## Environment Variables

### Required Secrets
- `CODECOV_TOKEN` - Codecov upload token (for private repos)

### Available in Workflow
- `GITHUB_TOKEN` - Automatically provided by GitHub
- `GITHUB_REPOSITORY` - Repository name
- `GITHUB_SHA` - Commit SHA
- `GITHUB_REF` - Branch/tag reference

## Performance Tips

1. **Generate coverage once per job** - `composer cover` runs the tests and writes coverage.xml in a single pass
2. **Cache Composer dependencies** - Saves ~30-60 seconds per run
3. **Run jobs in parallel** - The PHP 8.4 and PHP 8.5 jobs run simultaneously
4. **Validate composer.json early** - `composer validate` runs before installing dependencies

## Monitoring

### View Workflow Runs
- Go to Actions tab in GitHub repository
- Click on the Test & Lint workflow
- View individual job logs

### View Coverage Reports
- Visit [Codecov dashboard](https://codecov.io/gh/horat1us-oss/yii2-scheduling)
- See coverage trends over time
- Compare coverage between branches/PRs

## Best Practices

1. **Always run tests locally** before pushing
2. **Keep test suite fast** - Currently ~40ms total
3. **Monitor coverage trends** - Don't let it decrease
4. **Fix failing CI immediately** - Don't merge with failing tests
5. **Update dependencies regularly** - Keep composer.lock up to date

## Resources

- [GitHub Actions Documentation](https://docs.github.com/en/actions)
- [Codecov Documentation](https://docs.codecov.com/)
- [PHPUnit Documentation](https://phpunit.de/documentation.html)
- [Xdebug Coverage](https://xdebug.org/docs/code_coverage)
