---
id: version-und-build
title: Version and build
area: admin
scope: core
right:
pages: /system/version, /system/status
tools: whoami
commands: page-status, page-version
since: 1.4
---

## Purpose

The version tells you which state the app is in. The build tells you exactly which release is running: when something is wrong, you name the build, and the developers know which state you are looking at.

## How to

A build looks like this: **1.1 · Build 412 · a1b2c3d**. That is the version, the running number of the release and the identifier of the commit (the state of the program code).

1. Look in the sidebar below the user menu. The version is there, and next to it on the right **MCP**.
2. Point at the version with the pointer, or move to it with the Tab key. A hint shows the version, the build, when it was built and, except on the live system, the environment (for example «TEST»).
3. Choose the version. The **{{ui:nav.version}}** page opens. At the top, under **{{ui:build.installation}}**, you see the version, the build, the date and, except on the live system, the environment.
4. To put the build into an error report, choose the button with the copy icon to the right of it (**{{ui:build.copy}}**). The app copies the whole identifier, for example «1.1 · Build 412 · a1b2c3d», and confirms it briefly. Paste it into your report. Below are the earlier versions and what they brought; turn on **{{ui:systemVersion.showPlanned}}** to see the planned ones too.
5. To check that everything runs the same state, open **{{ui:nav.admin}} → {{ui:nav.status}}**. The rows **{{ui:systemStatus.frontend}}** and **{{ui:systemStatus.backend}}** each show the build and the commit identifier.

## Good to know

- The commit identifier after the dot is the same for frontend and backend when everything fits. If they differ, the status page shows the note «{{ui:systemStatus.buildsDiffer}}». It is a warning, not an error. Reload the page. If the note stays, report it with the copied build.
- On the test system a «TEST» band at the top shows that you are not working on the real data. The build is shown there as everywhere.
- When the app is developed on your own computer, the build is called **dev**, and the commit identifier ends in **-dirty** if changes are not yet saved.
- If you see only the version and no build, the app could not load the information. The app works all the same.
- The information is not secret. It contains no addresses and no credentials.

## For agents

An agent sees the state without another call: besides the account, `whoami` returns the object `build` with `version`, `build`, `shortSha` and `environment`. In a report or an error message it names them as «1.1 · Build 412 · a1b2c3d». In addition, `GET /status` of the API returns the object `build`, with `builtAt` as well.

## Example prompts

- Use `whoami` to check which build the planner runs on, and name it as «version · build · identifier».
- I am reporting an error in the project [project]. Write a comment on it that names the build it occurs on.
