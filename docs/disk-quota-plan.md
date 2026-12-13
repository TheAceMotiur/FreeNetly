# Disk quota plan

The panel checks the disk limit for its own uploads, saves and zip work. FTP,
cron jobs and other writes by the site user do not pass this check. A real
quota stops those writes on the file system.

## Goal

- Each site user cannot write more than the disk limit of its package.
- The account page shows the same number that the file system enforces.
- A full disk does not break the panel or other sites.

## Option A: XFS project quotas (best)

Use this when `/var` is on XFS.

1. Take a backup and test on a copy of the server first.
2. Check the file system: `df -T /var` and `xfs_info /var`.
3. Add `prjquota` to the mount options for `/var` in `/etc/fstab`.
4. Reboot in a maintenance window. A mount option cannot change at run time.
5. Create one project per site. Use the site id as the project id.
6. Add a helper action `quota:set <domain> <megabytes>`. It writes
   `xfs_quota -x -c 'project -s ...'` and a limit.
7. Add `quota:report <domain>` with `xfs_quota -x -c 'report -p -h'`.
8. Point the account page at the report, not at `du`.
9. Test: fill a site over its limit by FTP and by cron. Both must fail.
10. Test: the panel upload must show the same error.

Rollback: remove `prjquota` from `/etc/fstab` and reboot. The files stay.

## Option B: ext4 project quotas

Use this when `/var` is on ext4 (4.5 or newer).

1. Back up and test on a copy.
2. `tune2fs -O project,quota /dev/<device>`
3. Add `prjquota` to `/etc/fstab` and reboot.
4. The rest is the same as Option A, but use the ext4 project quota tools
   (`setquota`, `repquota`) and the project id files.

`e2fsck` may be needed after enabling the features. Plan downtime.

## What changes in the panel

- The helper gets `quota:set` and `quota:report`.
- A migration adds `disk_mb` to the site, copied from the package.
- The account page reads the quota report.
- Package changes call `quota:set`.
- The FTP user and the site user are in one project, so both count together.
- The panel keeps its own check as a fast, friendly error before the write.

## Not in scope

- Bandwidth enforcement. The panel measures it from the log but does not stop
  traffic. Traffic shaping needs `tc` and a separate design.
- Inode quotas. Use them only if small-file abuse is a real risk.

## Order of work

1. Write the helper actions and the panel display.
2. Test them on a VM with a small file system.
3. Run the migration and the mount change on the server.
4. Check FTP, cron, file manager and backups.
5. Write the result in the README.
