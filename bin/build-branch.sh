#!/usr/bin/env bash
#
# Build each new commit of the source branch on to the build branch.
#
# The build branch is an orphan branch holding the plugin as it is shipped:
# the files of `npm run plugin-zip`, including the editor assets built from
# `src/`, which the source branch does not track. One commit is made for each
# commit of the source branch, in order, so the branch can be checked out at
# any point of the plugin's history without installing npm packages. Each
# build commit names the commit it was built from, see COMMIT_URL_BASE.
#
# A commit that changes nothing the plugin ships, eg a test or a workflow, is
# committed empty rather than skipped, so every source commit has a build
# commit to match it.
#
# The branch carries a `composer.json` of its own, written from the source
# commit's, see `write_composer_json()`.
#
# The node version is set up from the `.nvmrc` of each commit being built
# rather than once for the run: a commit built with the version it was written
# for is the one the plugin shipped.
#
# The author and committer of a build commit are those of the commit it was
# built from, dates included, so the branch reads as the source branch does.
#
# Nothing is pushed: the caller pushes the build branch, see
# `.github/workflows/build-branch.yaml`.
#
# Usage: bin/build-branch.sh
#
# Environment:
#   SOURCE_BRANCH  Branch to build from. Default `main`.
#   BUILD_BRANCH   Branch to build on to. Must exist. Default `build`.
#   BASE_COMMIT    First commit to build, used only when the build branch
#                  names no commit of its own.

set -euo pipefail

SOURCE_BRANCH="${SOURCE_BRANCH:-main}"
BUILD_BRANCH="${BUILD_BRANCH:-build}"

# The first commit of the source branch to build.
#
# Only used when the newest commit of the build branch names no commit of the
# source branch, ie when the build branch has just been created.
BASE_COMMIT="${BASE_COMMIT:-96036e26099e2224901123042695a2026bd7ac9c}"

# Base of the URL a build commit names its source commit by.
COMMIT_URL_BASE="https://github.com/peterwilsoncc/very-basic-seo/commit"

# Name of the plugin directory inside the zip file `npm run plugin-zip` builds.
PLUGIN_SLUG="very-basic-seo"

# A file the zip file must hold, so a failed build is not committed.
#
# `npm run plugin-zip` builds the zip file whether or not the build before it
# succeeded, and the built assets are the only thing the build branch carries
# that the source branch does not.
BUILD_ARTIFACT="build/editor.js"

# Files the zip file must hold as well, for a commit that has routes to build.
#
# `npm run build` runs `@wordpress/scripts` and then `@wordpress/build`, which
# write to the same directory. A zip file built after the second failed still
# holds the first's assets, so BUILD_ARTIFACT alone no longer says the build
# succeeded. Without these the settings page falls back to the form the plugin
# renders itself, see `is_boot_page_available()`, and nothing reports it.
#
# Required only of a commit whose source tree has ROUTE_SOURCE, so the commits
# from before the settings page was built are built as they were.
ROUTE_SOURCE="routes"
ROUTE_ARTIFACTS=(
	"build/routes.php"
	"build/routes/settings/content.min.asset.php"
)

# Files of the build branch that are not in the zip file.
#
# Kept as the build branch has them, rather than rebuilt from the source
# branch: they describe the build branch itself. The `.gitignore` is what
# keeps the zip file's `package.json` and `composer.json` out of the branch;
# the manifest the branch does carry is written past it, see
# `write_composer_json()`.
PRESERVED_PATHS=( .gitignore .gitattributes )

# Keys of the source `composer.json` left out of the build branch's.
#
# They configure the development repository, which the build branch is not: it
# holds the plugin as it is installed. See `write_composer_json()`.
COMPOSER_DEV_KEYS=( require-dev config )

REPO_DIR="$( git rev-parse --show-toplevel )"
WORK_DIR="$( mktemp -d )"
SOURCE_TREE="$WORK_DIR/source"
BUILD_TREE="$WORK_DIR/build"
ZIP_TREE="$WORK_DIR/zip"

cleanup() {
	cd "$REPO_DIR"
	git worktree remove --force "$SOURCE_TREE" > /dev/null 2>&1 || true
	git worktree remove --force "$BUILD_TREE" > /dev/null 2>&1 || true
	rm -rf "$WORK_DIR"
}
trap cleanup EXIT

# Write a message to stderr and exit.
fail() {
	echo "Error: $1" >&2
	exit 1
}

# Set up the node version of the `.nvmrc` in the current directory.
#
# fnm and nvm are both looked for, so the script runs on a development machine
# as well as in GitHub Actions. Where neither is installed the node on the
# PATH is used, provided it is the major version the commit asks for.
setup_node() {
	local requested installed

	if [ ! -f .nvmrc ]; then
		command -v node > /dev/null 2>&1 || fail 'This commit has no .nvmrc and node is not installed.'
		echo "This commit has no .nvmrc, using node $( node --version ) from the PATH."
		return 0
	fi

	if command -v fnm > /dev/null 2>&1; then
		echo "Setting up node with fnm."
		eval "$( fnm env --shell bash )"
		fnm use --install-if-missing
		return 0
	fi

	if [ -s "${NVM_DIR:-$HOME/.nvm}/nvm.sh" ]; then
		echo "Setting up node with nvm."
		# shellcheck disable=SC1091 # Sourced from the machine running the script.
		. "${NVM_DIR:-$HOME/.nvm}/nvm.sh"
		nvm install
		nvm use
		return 0
	fi

	command -v node > /dev/null 2>&1 || fail 'Neither fnm, nvm nor node is installed.'

	requested="$( tr -d '[:space:]v' < .nvmrc )"
	installed="$( node --version | tr -d 'v' )"

	if [ "${installed%%.*}" != "${requested%%.*}" ]; then
		fail "Neither fnm nor nvm is installed, and node $installed is not the node $requested this commit asks for."
	fi

	echo "Neither fnm nor nvm is installed, using node $installed from the PATH."
}

# Write the build branch's `composer.json` from the source commit's.
#
# The plugin is a `wordpress-plugin` package, and the build branch is the one
# that is installed: it holds the editor assets the source branch does not.
# So the branch ships a manifest, rather than relying on the one the zip file
# carries, which is the development repository's.
#
# Every key is carried through in the order it is written, bar the dev-only
# ones, see COMPOSER_DEV_KEYS. A key added to the source manifest reaches the
# build branch without this script being changed.
#
# Run from the build tree, with node already set up for the commit.
#
# $1 Path to the source commit's `composer.json`.
# $2 Path to write the build branch's to.
write_composer_json() {
	local source="$1" target="$2"

	COMPOSER_DEV_KEYS="${COMPOSER_DEV_KEYS[*]}" node -e '
		const fs = require( "fs" );
		const [ source, target ] = process.argv.slice( 1 );
		const manifest = JSON.parse( fs.readFileSync( source, "utf8" ) );

		for ( const key of process.env.COMPOSER_DEV_KEYS.split( " " ) ) {
			delete manifest[ key ];
		}

		fs.writeFileSync( target, JSON.stringify( manifest, null, 4 ) + "\n" );
	' "$source" "$target"
}

# Get the commit of the source branch the build branch was last built from.
#
# Read from the newest commit's message, which names its source commit as a
# URL. The oldest hash of the message is ignored in favour of the newest, so a
# commit quoting another hash in its own message is read correctly, and a hash
# that is not a commit of the source branch is ignored.
#
# Echoes an empty string when the message names no commit of the source branch.
read_last_source_commit() {
	local candidate found=''

	while read -r candidate; do
		git cat-file -e "${candidate}^{commit}" > /dev/null 2>&1 || continue
		git merge-base --is-ancestor "$candidate" "$SOURCE_BRANCH" || continue
		found="$candidate"
	done < <( git log -1 --format=%B "$BUILD_BRANCH" | grep -oE '[0-9a-f]{40}' || true )

	echo "$found"
}

cd "$REPO_DIR"

git show-ref --verify --quiet "refs/heads/$SOURCE_BRANCH" \
	|| fail "The source branch $SOURCE_BRANCH does not exist."

if ! git show-ref --verify --quiet "refs/heads/$BUILD_BRANCH"; then
	git show-ref --verify --quiet "refs/remotes/origin/$BUILD_BRANCH" \
		|| fail "The build branch $BUILD_BRANCH does not exist, locally or on origin."

	git branch --quiet "$BUILD_BRANCH" "origin/$BUILD_BRANCH"
fi

SOURCE_HEAD="$( git rev-parse "$SOURCE_BRANCH" )"
LAST_SOURCE_COMMIT="$( read_last_source_commit )"

COMMITS=()

if [ -n "$LAST_SOURCE_COMMIT" ]; then
	echo "The build branch was last built from $LAST_SOURCE_COMMIT."
	RANGE="$LAST_SOURCE_COMMIT..$SOURCE_HEAD"
else
	echo "The build branch names no commit of $SOURCE_BRANCH, building from $BASE_COMMIT."

	git cat-file -e "${BASE_COMMIT}^{commit}" > /dev/null 2>&1 \
		|| fail "The base commit $BASE_COMMIT is not a commit of this repository."
	git merge-base --is-ancestor "$BASE_COMMIT" "$SOURCE_HEAD" \
		|| fail "The base commit $BASE_COMMIT is not on $SOURCE_BRANCH."

	COMMITS+=( "$BASE_COMMIT" )
	RANGE="$BASE_COMMIT..$SOURCE_HEAD"
fi

while read -r commit; do
	[ -n "$commit" ] || continue
	COMMITS+=( "$commit" )
done < <( git log --reverse --format=%H "$RANGE" )

if [ "${#COMMITS[@]}" -eq 0 ]; then
	echo "The build branch is up to date with $SOURCE_BRANCH."
	exit 0
fi

echo "Building ${#COMMITS[@]} commit(s)."

git worktree add --quiet --detach "$SOURCE_TREE" "$SOURCE_HEAD"
git worktree add --quiet "$BUILD_TREE" "$BUILD_BRANCH"

for commit in "${COMMITS[@]}"; do
	echo "::group::Building $( git log -1 --format='%h %s' "$commit" )"

	author_name="$( git log -1 --format=%an "$commit" )"
	author_email="$( git log -1 --format=%ae "$commit" )"
	author_date="$( git log -1 --format=%aI "$commit" )"
	committer_name="$( git log -1 --format=%cn "$commit" )"
	committer_email="$( git log -1 --format=%ce "$commit" )"
	committer_date="$( git log -1 --format=%cI "$commit" )"
	message="$( git log -1 --format=%B "$commit" )"

	# Check out the commit, leaving nothing of the one before it behind.
	git -C "$SOURCE_TREE" checkout --quiet --detach "$commit"
	git -C "$SOURCE_TREE" reset --quiet --hard
	git -C "$SOURCE_TREE" clean -xdfq

	cd "$SOURCE_TREE"

	setup_node
	node --version
	npm --version

	npm ci
	npm run plugin-zip

	[ -f "$PLUGIN_SLUG.zip" ] || fail "No $PLUGIN_SLUG.zip was built for $commit."

	rm -rf "$ZIP_TREE"
	mkdir -p "$ZIP_TREE"
	unzip -q "$PLUGIN_SLUG.zip" -d "$ZIP_TREE"

	[ -f "$ZIP_TREE/$PLUGIN_SLUG/$BUILD_ARTIFACT" ] \
		|| fail "The zip file built for $commit has no $BUILD_ARTIFACT, so the build failed."

	if [ -d "$SOURCE_TREE/$ROUTE_SOURCE" ]; then
		for artifact in "${ROUTE_ARTIFACTS[@]}"; do
			[ -f "$ZIP_TREE/$PLUGIN_SLUG/$artifact" ] \
				|| fail "The zip file built for $commit has no $artifact, so the route build failed."
		done
	fi

	# Replace the build tree with the contents of the zip file.
	cd "$BUILD_TREE"
	find . -mindepth 1 -maxdepth 1 ! -name .git -exec rm -rf {} +
	cp -R "$ZIP_TREE/$PLUGIN_SLUG/." .

	for path in "${PRESERVED_PATHS[@]}"; do
		if git cat-file -e "HEAD:$path" > /dev/null 2>&1; then
			git checkout --quiet HEAD -- "$path"
		fi
	done

	# Written after the zip file's copy, which it replaces. Added with
	# --force: the branch's own `.gitignore` keeps the zip file's manifest
	# out, and `git add --all` would skip this one with it.
	if [ -f "$SOURCE_TREE/composer.json" ]; then
		write_composer_json "$SOURCE_TREE/composer.json" composer.json
		git add --force -- composer.json
	fi

	git add --all

	GIT_COMMITTER_NAME="$committer_name" \
	GIT_COMMITTER_EMAIL="$committer_email" \
	GIT_COMMITTER_DATE="$committer_date" \
		git commit \
			--quiet \
			--allow-empty \
			--no-gpg-sign \
			--no-verify \
			--cleanup=whitespace \
			--author="$author_name <$author_email>" \
			--date="$author_date" \
			--message="$message" \
			--message="Source: $COMMIT_URL_BASE/$commit"

	cd "$REPO_DIR"

	echo "::endgroup::"
	echo "Built $( git log -1 --format='%h %s' "$commit" ) as $( git rev-parse --short "$BUILD_BRANCH" )."
done

echo "Done. $BUILD_BRANCH is at $( git rev-parse "$BUILD_BRANCH" )."
