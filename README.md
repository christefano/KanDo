# KanDo

*KanDo* adds a command modal to Kanboard. Press Cmd-K / Ctrl-K to open KanDo, type a few letters to find tasks, projects, and pages. Other plugins (like [BusyBee](https://github.com/christefano/BusyBee), [SortaFolders](https://github.com/christefano/SortaFolders), and [TimeLord](https://github.com/christefano/TimeLord)) can add their own commands.


## What KanDo does

- Opens with Cmd-K or Ctrl-K, and optionally opens with `/` when you're not typing in a field. A search icon in the header opens it, too, so it works on mobile.
- Lists the pages you can open: Dashboard, My tasks, My subtasks, My projects, Search, Notifications, My activity stream, My profile, and New project (when your role allows it). Admins also get the settings pages: Application, Email, Project, Board, Tags, Link labels, Currency rates, Integrations, Webhooks, API, Users, Groups, Plugins, and KanDo. Admins see a settings page for SortaFolders, CommentTater, DraftPunk, Wiki, or SkinJob when that plugin is installed. Each page is checked against your role on the server, so you never see a link that would give an "Access denied" message.
- Lists your projects, and the commands for the project you're in: Board, List, New task, Project overview, Project activity, Custom filters, Analytics, and Project settings. Each one shows only when your role lets you open it.
- Finds tasks and projects as you type. The server only searches projects you belong to (admins see every active project), so a task title from someone else's project is never shown. A search lists up to 8 tasks and 5 projects, and reads the first 100 characters you type.
- Finds a task by its ID, too. Typing `123` or `#123` lists task 123 as long as it's in one of your projects.
- Runs commands that other plugins register (see "Adding commands" below).
- Opens a result in a new tab with Cmd-Enter or Ctrl-Enter.
- Admins can change the shortcut, turn the shortcut off, turn the `/` key on or off, and pick the focus color.


## Screenshots

![The modal open over a project board in Classic (light), listing the Pages group.](docs/screenshots/classic-command-list.jpg)

With nothing typed in, the command modal lists the pages you can open.

![The modal in Classic (light) after typing "reminder", showing matching tasks, a project, and a workspace.](docs/screenshots/classic-search-projects.jpg)

Type a few letters, and KanDo lists your projects and tasks.

The modal inherits its colors from the active theme. These are [Gitano](https://github.com/christefano/LoveTheme) in dark mode.

![The modal open over a project board in Gitano (dark), listing the Pages group.](docs/screenshots/gitano-dark-command-list.jpg)

Type a few letters, and KanDo lists your projects and tasks. If [SortaFolders](https://github.com/christefano/SortaFolders) is installed, folders appear, too, using whatever term is set by the Kanboard admin (folders, spaces, workspaces, etc.)

![The modal in Gitano (dark) after typing "reminder", showing matching tasks, a project, and a workspace.](docs/screenshots/gitano-dark-search.jpg)


## Command groups

The modal groups its results: pages and projects come from KanDo, "This project" lists the commands for the project you're in, "Administration" lists the admin pages, and themes and plugins can add their own groups.

Task actions (set status, assign, set a due date, close, etc.) only show while a task is selected. A theme registers them with a `when` function (see "Adding commands"). The selector opens after the modal closes, so it keeps the keyboard focus.


## Keyboard

| Key | What it does |
|---|---|
| Cmd-K or Ctrl-K | Open or close the modal |
| `/` | Open the modal (outside text fields only) |
| Up and Down | Move through the results |
| Home and End | Jump to the first or last result |
| PageUp and PageDown | Move eight results at a time |
| Enter | Run the result |
| Cmd-Enter or Ctrl-Enter | Open the result in a new tab |
| Escape | Close the modal and return to where you were |

While results are showing, Home and End move through the results rather than navigating in the command modal textfield.


## Search notes

Search is case-insensitive, but accented letters depend on your database. SQLite folds the case of plain ASCII letters only, so `élan` doesn't find `Élan vital` there. MySQL and PostgreSQL follow their collation or locale and usually do. Chinese, Japanese, and Arabic text works on all three.

The characters `%` and `_` are plain text. They're left out of the database pattern, and the results are then checked for the text you typed. A search made only of those characters finds nothing.

What you type travels in the URL of the search request (`...action=search&q=bulk`). Web servers and proxies usually record the URL, so keep in mind that those searches show up in their access logs. Nothing is stored in your browser, and the response is marked `no-store`.

If your session ends while the modal is open, it shows a "Sign in again" row that opens the login page. If the first load of the command list fails, the modal asks again the next time you open it.


## Settings

The settings have their own page at **Settings -> KanDo**, and only admins can see it.

- **Shortcut** is Cmd-K / Ctrl-K (the default), Cmd-Shift-K / Ctrl-Shift-K, or Off. Off still leaves the header button working.
- **Open with /** is Yes (the default) or No.
- **Focus color** is the border around the focused field or row in the modal. The default is `#3366cc`.


## Adding commands

Themes and plugins add their own commands to the modal, and there are two ways to do it: a browser command runs JavaScript in the page, or a server command is a link that your plugin adds in PHP, so it can check roles before anyone sees it.


### Command IDs

Every command has an ID that's unique across the whole modal, and it starts with your plugin or theme name, then a dot. Use lowercase letters, digits, and hyphens, for example `lineup.set-status` or `tagalong.copy-token`.

KanDo's own commands use `kando.`, and core pages use `core.`. Don't use either prefix.

A second command with an id that's already taken is refused with a console warning. The first one stays. To replace your own command, unregister it first.


### Browser commands

Call `KanDo.register()` with one command:

```js
(window.KanDo = window.KanDo || []).push({
    id: 'lineup.set-status',
    title: 'Set status',
    group: 'Lineup',
    keywords: ['state', 'column', 'move'],
    icon: 'flag',
    when: function (ctx) { return ctx.taskId > 0; },
    run: function (ctx) { openStatusMenu(ctx.taskId); }
});
```

The `push` form works whether or not KanDo has loaded yet (its script is deferred). Once it's loaded, `window.KanDo.register(command)` does the same thing and returns true when the command was added.

| Field | Required | What it is |
|---|---|---|
| `id` | yes | The unique id (see "Command ids") |
| `title` | yes | The text in the list. Keep it short and start with a verb ("Set status"). |
| `group` | no | The heading the command sits under. The default is "Commands". |
| `keywords` | no | Other words that should find it. Typing matches the title, the group, and these. |
| `icon` | no | A Font Awesome 4.7 name without `fa-`, such as `flag`. Kanboard ships no other icon set. |
| `run` | one of `run` or `url` | A function that runs the command. It gets the context object below. |
| `url` | one of `run` or `url` | A link to open instead of a function. It must start with `?` or a single `/`. Tabs, line breaks, and backslashes anywhere in it are refused (a browser would read `/<tab>/host` as another site). |
| `when` | no | A function that returns true when the command should show. It's called with the context object each time the list is drawn (on every keystroke, too), so keep it fast. |

The context object passed to `run` and `when` has these fields:

| Field | What it is |
|---|---|
| `projectId` | The project of the current page, or 0 |
| `taskId` | The task of the current page, or 0 |
| `query` | What was typed when the command ran |
| `newTab` | True when Cmd-Enter or Ctrl-Enter was pressed |
| `close()` | Closes the modal. It closes by itself after `run` returns, so you only need this inside a callback. |

Other calls:

- `KanDo.push(command, ...)` registers one or more commands and returns how many are registered now. It's the same call as the `push` form above, so it also works once KanDo has loaded.
- `KanDo.unregister(id)` removes a command and returns true if it was there.
- `KanDo.open(text)` opens the modal, with `text` already typed if you pass it.
- `KanDo.close()` closes it.
- `KanDo.contract` is the contract number (1 for 1.0.0), so a theme can check before relying on a field.
- `KanDo.version` is the plugin version as a string, such as `1.0.0`.

A command that can't be read (a getter that throws, say) is refused with a console warning. It never stops the others.

KanDo fires a `kando:ready` event on `document` once it has loaded.


### Server commands

A plugin listens to the `kando:commands` hook in its `initialize()`. The listener gets the signed-in user and the current project id, and it returns a list of commands:

```php
$this->hook->on('kando:commands', function (array $user, $projectId) {
    if (! $this->helper->user->hasAccess('ReportController', 'show')) {
        return array();
    }

    return array(
        array(
            'id' => 'reports.open',
            'title' => t('Open reports'),
            'group' => t('Reports'),
            'keywords' => array('charts', 'stats'),
            'icon' => 'bar-chart',
            'url' => $this->helper->url->to('ReportController', 'show', array('plugin' => 'Reports')),
        ),
    );
});
```

Server commands take the same fields as browser commands, except `run` and `when`. A server command needs a `url`, and the role check goes in your listener. KanDo drops a command with a missing field, a taken id, or a `url` that isn't a same-site link (see the `url` field above). The server logs each dropped command at debug level, with the id and the reason.

The text is sent as it is and shown as plain text, never as HTML, so `<b>` in a title shows as `<b>`. Don't escape it yourself.

A listener that throws is logged and skipped. The core commands and the other plugins' commands still show. KanDo keeps the first 500 hooked commands and drops the rest.

`$projectId` is 0 outside a project. When it isn't 0, the user can already see that project, because Kanboard checks it before your listener runs.


## Theming

KanDo draws itself with around ten CSS variables. The defaults follow Kanboard's own theme, so plain Kanboard doesn't need anything. A theme sets the variables on `body` (or any ancestor of the modal) and KanDo picks that up. It works for light, dark, and auto themes, because you can point the variables at your own theme variables.

| Variable | What it sets | Default |
|---|---|---|
| `--kando-surface` | The dialog background | Kanboard's page background |
| `--kando-text` | Text | Kanboard's primary text color |
| `--kando-muted` | Icons, hints, and the text on the right | Kanboard's light text color |
| `--kando-border` | Lines inside and around the dialog | 18% of the text color |
| `--kando-accent` | The marker and icon on the active row | Kanboard's link color |
| `--kando-selected` | The background of the active row | 16% of the accent |
| `--kando-focus` | The focus ring and the line under the search field | The accent |
| `--kando-radius` | Corner radius of the dialog | 8px |
| `--kando-shadow` | Shadow of the dialog | A soft dark shadow |
| `--kando-font` | Font family | The page's font |

Two more variables change the density. `--kando-row` is the row height (36px by default, and always 44px on a phone). Change the type size with `.kando-root { font-size: 13px; }`. Keep it at 12px or more.

Example for a theme with dense rows and square corners:

```css
body[data-lovetheme-skin="jericho"] {
    --kando-surface: var(--jr-surface);
    --kando-text: var(--jr-fg);
    --kando-radius: 3px;
    --kando-row: 26px;
}
```

## Install

See [INSTALL.md](INSTALL.md).


## Compatibility

Kanboard 1.2.55 or later, on any PHP version that Kanboard supports. It changes no core file and overrides no template or service.


## Other plugins

Other plugins by the same author:

- [BusyBee](https://github.com/christefano/BusyBee) adds one-click questions about your projects and tasks like "What is late?" and "Who's overloaded?" to the top of Kanboard's dashboard pages. [KanDo](https://github.com/christefano/KanDo) adds BusyBee's actions to its command modal.
- [CommentTater](https://github.com/christefano/CommentTater) lets you update a task's fields while posting a comment and allow comments with task changes but without any text. [HmmYeah](https://github.com/christefano/HmmYeah) converts its *Update task* form's task time and estimates, too.
- [DraftPunk](https://github.com/christefano/DraftPunk) is a Kanboard CMS that adds a home page and nested pages. Pages can be public or limited to logged-in users, groups, and projects, have their own URLs and revision histories, and can be locked from edits or archived (unpublished).
- [FetchQuest](https://github.com/christefano/FetchQuest) makes Kanboard pages load faster using prefetch. Hover over a link to invisibly fetch the page in the background, and click the link to swap it in without a full reload.
- [HmmYeah](https://github.com/christefano/HmmYeah) lets you enter task time and estimates as hours and minutes. By default, Kanboard uses decimal hours, and *HmmYeah* converts time entries entered as `1h 25m` or `1:25` into `1.42` on the fly.
- [LoveTheme](https://github.com/christefano/LoveTheme) is an appearance switcher that brings a variety of modern layouts and themes to Kanboard. It also adds support for custom favicons, site logos, and login page styling, and it has a [Customizer](https://github.com/creecros/Customizer) import option, too.
- [NotifyMe](https://github.com/christefano/NotifyMe) emails you about your own actions in a project, adds a vacation mode, notifies users of failed login attempts, and gives admins control of how many notifications are shown in the Notifications menu.
- [NotKanboard](https://github.com/christefano/NotKanboard) helps whitelabel Kanboard with your own product name. It replaces “Kanboard” in page titles, outgoing emails, and a few other places with whatever custom string you set in NotKanboard’s config.php file.
- [SortaFolders](https://github.com/christefano/SortaFolders) lets admins and project managers sort projects into folders, add folder notes and descriptions, set a global folder icon, change the term used for "Folders" to Portfolios, Project groups, Spaces, etc., and grant access to users and groups who are in a project to other projects in the same folder.
- [TagAlong](https://github.com/christefano/TagAlong) extends [Mailmagik](https://github.com/creecros/Mailmagik) and groups every email about one task into one email thread, points Reply-To to the reply-by-email address, allows Kanboard admins to customize the email subject format, and can filter autoreplies (like out-of-office messages), email signatures, and quoted text out of incoming emails.
- [TimeLord](https://github.com/christefano/TimeLord) lets you log time on tasks without leaving the current page. Use its modal dialog to find a task and enter time and estimates. You can also undo an entry and see what you logged lately. [KanDo](https://github.com/christefano/KanDo) adds TimeLord's actions to its command modal.


## License

GPL v2. See [LICENSE](LICENSE).
