#!/bin/sh
#
# Moves application files in storage/app to storage/app/private, the folder of the "local" disk,
# which is the default disk (see config/filesystems.php).
#
# Run once on each site that predates the change, after pulling the code:
#   sh scripts/move-storage-to-private.sh
#
# Safe to run again: anything already moved is skipped.

set -eu

cd "$(dirname "$0")/../storage/app"
mkdir -p private

move() {
    source=$1
    target=private/$(basename "$source")

    [ -e "$source" ] || return 0

    if [ -e "$target" ]; then
        echo "skipped $source: $target already exists" >&2
        return 0
    fi

    mv "$source" "$target"
    echo "moved $source to $target"
}

move page_content
move chat_histories
move scratch_pad.txt
move public/checklists

# Livewire's temporary uploads are short-lived and now go to private/livewire-tmp.
if [ -d livewire-tmp ]; then
    rm -rf livewire-tmp
    echo "removed livewire-tmp"
fi
