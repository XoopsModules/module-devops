# XOOPS module DevOps

**You write the module. This finds the mistakes, before your users do.**

It adds automatic checks to a XOOPS module. After that, GitHub looks at every change by itself and tells you when something is wrong.

## Why?

XOOPS modules have to run on many versions of PHP, and with a XOOPS that keeps moving. Nobody can try every page on every version after each change. So mistakes reach the users, and the developer hears about them from the forum.

A real example: the first check of a new and carefully written module found this:

~~~text
admin/article.php
  213  Call to an undefined method Xoops\ModuleTools\Common\Resizer::resizeImage()
~~~

This method exists only in an older version of the class. Every time somebody uploaded an image in the administration, it ended with an error page. The check saw it at once.

## What do I get?

| Without it | With it |
|---|---|
| You try your module on the PHP you have | Every change is read by all PHP versions that your module supports |
| Users find the mistakes | You see them before you publish |
| A pull request: is it safe to merge? | A green or a red mark answers the first questions |
| You pack the ZIP by hand and forget a file, or ship your tests | You set a version tag, and GitHub makes a clean release with ZIP and tar.gz |
| Somebody installs a version that does not fit their XOOPS | XOOPS offers only the releases that fit |
| Every module has its own settings, and all get old | We keep them up to date here, for all modules |

It does not replace trying your module in the browser. It cannot know whether a page does what you want.

## What do I have to do?

**Usually nothing.** We set up your module, try it and send you a pull request. You merge it, and that is all.

If you want to do it yourself, you need PHP 8.4, [Composer](https://getcomposer.org/download/) and Git:

1. Download this repository.
2. Drag the folder of your module onto **`xoops-module.cmd`** and press **1**.
3. Commit the new files.

On Linux and macOS: `php bin/xoops-module.php setup ../mymodule`

## And every day?

You work as before. GitHub does the checks for every pull request, and when you push to the main branch of your module.

If you want to know the result before you push, there are two commands in the folder of your module:

| Command | What it does |
|---|---|
| `composer check` | Runs all checks and says in plain words what to fix |
| `composer fix` | Tidies up the formatting for you |

On Windows, you can also drag the folder onto `xoops-module.cmd` and press **2** or **3**.

## Questions

**Does it change my code?** No. Setting up adds settings for the checks and changes `composer.json`, `.gitignore` and `.gitattributes`. It takes out old files such as `.codeclimate.yml`, and tells you before. Only `composer fix` touches your code: spaces, line breaks and the like.

**My module is old and has hundreds of findings.** That is normal. They go on a list once and do not stop you. Only new mistakes do. Take care of the old ones when you have time.

**Do my users get these files?** No. The ZIP of a release leaves them out.

**How strict is it?** For XOOPS 2.5 and 2.7 it reports only what can really go wrong. For 2.8 and 4.0, where modules are new or rewritten, the rules are strict.

**The check complains, but my code is right.** That can happen. [Tell us](https://github.com/XoopsModules/module-devops/issues), so that we correct it here for everybody.

**I don't want it any more.** Delete the files. Your module does not need them to run.

## More

- [Step by step](docs/TUTORIAL.md): your first ten minutes
- [Reference](docs/REFERENCE.md): every command and file
- [Maintaining](docs/MAINTAINING.md): for the people who look after all modules
- [Pilot results](docs/pilot-results.md)

## License

GNU GPL 2.0 or later
