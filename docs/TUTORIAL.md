# Your first ten minutes

This page takes one module from "no checks" to "GitHub looks after it". The example module is called `mymodule`. If you got a pull request from us, merge it. You are done: the result is on the page **Actions** on GitHub. To see it on your own computer, run `composer install` and `composer check` in the folder of your module.

You need PHP 8.4, [Composer](https://getcomposer.org/download/), Git and a copy of your module from GitHub.

## 1. Say what your module needs

Look into `xoops_version.php`. These two lines must be there, with the versions that **your** module needs. This one needs XOOPS 2.7.4 and PHP 8.4:

~~~php
'min_xoops' => '2.7.4',
'min_php'   => '8.4',
~~~

Everything else follows from them: which PHP versions are checked, and which sites get your releases. XOOPS shows them to the administrators, too.

## 2. Set it up

Download [module-devops](https://github.com/XoopsModules/module-devops) and drag the folder of your module onto `xoops-module.cmd`. Press **1**.

On Linux and macOS: `php bin/xoops-module.php setup ../mymodule`

~~~text
Module:  mymodule, branch main
Needs:   XOOPS 2.7.4, PHP 8.4
Checked: PHP 8.4, 8.5, 8.6

24 new files, 2 changed: only settings for the checks. The code of your module stays as it is.
Go on? [Y/n]
~~~

Press Enter. The first time takes a few minutes, because the tools have to be downloaded.

## 3. Read the result

~~~text
143 older findings are now on a list (phpstan-baseline.neon). They do not stop you, only new ones do.

  PHP syntax ..................... OK
  Version and requirements ....... OK
  composer.json .................. OK
  Unit tests ..................... OK
  Mistakes in the code ........... OK
  Mistakes in the tests .......... OK
  Known problems in libraries .... OK
  Formatting ..................... suggestions (composer fix does it for you)
  Newer ways to write PHP ........ suggestions (composer rector shows them)

Everything is fine. GitHub will accept it.
~~~

- **OK**: nothing to do.
- **suggestions**: nice to have. They never stop you.
- **PLEASE FIX**: the file, the line and the reason are below the list.

Does "Unit tests" say **PLEASE FIX** with "This test is incomplete"? Then the module has empty tests that a tool made once, often in `tests/Unit/class`. Fill them or delete them.

The older findings are worth a look when you have time. Open `phpstan-baseline.neon` and search for "undefined method" first: these are the places where a page can stop with an error.

## 4. Commit and push

Commit the new files and push them, or open a pull request. From now on, GitHub runs the checks for every pull request, and for every push to this branch. You find the result as a green or red mark beside the commit, and on the page **Actions**.

## 5. Publish a version

1. Write the new version into `xoops_version.php` and the changelog, and commit.
2. Set a tag with this version, for example `v1.2.0`, and push it. For a test version, add a hyphen: `v1.2.0-Beta1`.

GitHub makes the release with a clean ZIP, and a `tar.gz` follows within a few hours. You can write your own text into the release afterwards. Leave the line with `min_xoops` in it: XOOPS reads it to offer your release only to sites that it fits.

## Later

When there are new settings, we send a pull request. You can also do step 2 again at any time: it updates the files and leaves your own ones alone.

Do you want to know more? The [reference](REFERENCE.md) explains every command and file.
