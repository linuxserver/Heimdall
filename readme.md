# Heimdall

[![Heimdall_Banner](https://i.imgur.com/iuV8w3y.png)](https://heimdall.site)

[![Discord](https://img.shields.io/discord/354974912613449730.svg)](https://discord.gg/CCjHKn4)
[![Docker Pulls](https://img.shields.io/docker/pulls/linuxserver/heimdall.svg)](https://hub.docker.com/r/linuxserver/heimdall/)
[![firsttimersonly](https://img.shields.io/badge/first--timers--only-friendly-blue.svg)](https://www.firsttimersonly.com/)
[![Paypal](https://heimdall.site/img/paypaldonate.svg)](https://www.paypal.me/heimdall)

___

Visit the website - https://heimdall.site
___

## About
As the name suggests Heimdall Application Dashboard is a dashboard for all your web applications. It doesn't need to be limited to applications though, you can add links to anything you like.

Heimdall is an elegant solution to organise all your web applications. It’s dedicated to this purpose so you won’t lose your links in a sea of bookmarks.

Why not use it as your browser start page? It even has the ability to include a search bar using either Google, Bing or DuckDuckGo.

![Heimdall demo animation](https://i.imgur.com/MrC4QpN.gif)

## Video
If you want to see a quick video of Heimdall in use, go to https://youtu.be/GXnnMAxPzMc

## Supported applications
You can use the app to link to any site or application, but Foundation apps will auto fill in the icon for the app and supply a default color for the tile. In addition, Enhanced apps allow you provide details to an apps API, allowing you to view live stats directly on the dashboard. For example, the NZBGet and Sabnzbd Enhanced apps will display the queue size, and download speed while something is downloading.

Supported applications are recognized by the title of the application as entered in the title field when adding an application. For example, to add a link to pfSense, begin by typing "p" in the title field and then select "pfSense" from the list of supported applications.

[![enhancedapps](https://img.shields.io/badge/dynamic/json.svg?label=Enhanced%20Apps&url=https%3A%2F%2Fapps.heimdall.site%2Fstats&query=enhanced_apps&colorB=3f8483&style=for-the-badge&logo=data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAABwAAAAjCAMAAACw/5reAAAAnFBMVEUAAADu7u7u7u7u7u7u7u7x8fHu7u7u7u7u7u7u7u7u7u7u7u7r6+vu7u7v7+/u7u7t7e3v7+/v7+/u7u7u7u7u7u7u7u7u7u7u7u7u7u7v7+/u7u7p6ent7e3v7+/v7+/v7+/u7u7u7u7u7u7u7u7t7e3////u7u7u7u7u7u7u7u7w8PDw8PDt7e3u7u7t7e3s7Ozu7u7t7e3u7u4TnCP6AAAAM3RSTlMA+9n3phHw3czC088M5Y5zG6mflWdJFumyfj4sB2NeTi7hiWlDOQPGt5lsMiG9hFQntpFqxQJtAAABnElEQVQoz2WRh3KrQAxFtYWO6ZhucItrynv6/3/LFnA24c6wurpnYBkJZvXduNix6+GXTo8qWnxUPU4m2w0O1ktTozPsftiZpejGlm7C2MWUnRcWOohIo36+PaKyDZdLUOgDXvqQfaT9kwkfvP3AN18E7Kl8hkJHMHSXSSadxaTtTNjJhMkfjFHKMqGlolg4T7mtCbcq8gBCotxkwklFLIQSlQoTHnVWQqzNxYQuzpfmqGVMc5ijHK5yAuIhxbZ5p/S92RZkjv5BKs6aosSIr0JrcXBo1FtICVINKRKK6u0GnraoN84O5KbhjRwYzxCJnQCMtotkdNxjq2F7dJ2RoGuXIBTvc3ROthdmat6hZ7cOyfcxKGV+wTxBkxQxTQTzWOFny/7qS2nzx37T7nbtZj9xu7zUr/323nVy0sQnhwMJktSZrl5v7CjgSQmWi+haUCY8sH4tyc/FGSKGouS+WqBJm8U2NIE/+nLu2tzpF/xVNGy02QzRClafC/ysVpDzQJuA8xXsKl8bv+pgpXz57H9Yy3J1lQNY62wUrW+mdzrylWS0QwAAAABJRU5ErkJggg==)](https://apps.heimdall.site/applications/enhanced)

[![foundationapps](https://img.shields.io/badge/dynamic/json.svg?label=Foundation%20Apps&url=https%3A%2F%2Fapps.heimdall.site%2Fstats&query=foundation_apps&colorB=3f8483&style=for-the-badge&logo=data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAABwAAAAjCAMAAACw/5reAAAAnFBMVEUAAADu7u7u7u7u7u7u7u7x8fHu7u7u7u7u7u7u7u7u7u7u7u7r6+vu7u7v7+/u7u7t7e3v7+/v7+/u7u7u7u7u7u7u7u7u7u7u7u7u7u7v7+/u7u7p6ent7e3v7+/v7+/v7+/u7u7u7u7u7u7u7u7t7e3////u7u7u7u7u7u7u7u7w8PDw8PDt7e3u7u7t7e3s7Ozu7u7t7e3u7u4TnCP6AAAAM3RSTlMA+9n3phHw3czC088M5Y5zG6mflWdJFumyfj4sB2NeTi7hiWlDOQPGt5lsMiG9hFQntpFqxQJtAAABnElEQVQoz2WRh3KrQAxFtYWO6ZhucItrynv6/3/LFnA24c6wurpnYBkJZvXduNix6+GXTo8qWnxUPU4m2w0O1ktTozPsftiZpejGlm7C2MWUnRcWOohIo36+PaKyDZdLUOgDXvqQfaT9kwkfvP3AN18E7Kl8hkJHMHSXSSadxaTtTNjJhMkfjFHKMqGlolg4T7mtCbcq8gBCotxkwklFLIQSlQoTHnVWQqzNxYQuzpfmqGVMc5ijHK5yAuIhxbZ5p/S92RZkjv5BKs6aosSIr0JrcXBo1FtICVINKRKK6u0GnraoN84O5KbhjRwYzxCJnQCMtotkdNxjq2F7dJ2RoGuXIBTvc3ROthdmat6hZ7cOyfcxKGV+wTxBkxQxTQTzWOFny/7qS2nzx37T7nbtZj9xu7zUr/323nVy0sQnhwMJktSZrl5v7CjgSQmWi+haUCY8sH4tyc/FGSKGouS+WqBJm8U2NIE/+nLu2tzpF/xVNGy02QzRClafC/ysVpDzQJuA8xXsKl8bv+pgpXz57H9Yy3J1lQNY62wUrW+mdzrylWS0QwAAAABJRU5ErkJggg==)](https://apps.heimdall.site/applications/foundation)

## Installing
Apart from the Laravel 11 dependencies, namely PHP >= 8.4, Ctype PHP Extension, cURL PHP Extension, DOM PHP Extension, Fileinfo PHP Extension, Filter PHP Extension, Hash PHP Extension, Mbstring PHP Extension, OpenSSL PHP Extension, PCRE PHP Extension, PDO PHP Extension, Session PHP Extension, Tokenizer PHP Extension, XML PHP Extension, the only other thing Heimdall needs is sqlite support and zip support (php-zip).

If you find you can't change the background make sure `php_fileinfo` is enabled in your php.ini. I believe `php_fileinfo` should be enabled by default, but one user came across the issue on a windows system.

Installation is as simple as cloning the repository somewhere, or downloading and extracting the zip/tar and pointing your httpd document root to the `/public` folder then creating the .env file and generating an encryption key (this is all taken care of for you with the docker). 

```
cd /path/to/heimdall
cp .env.example .env
php artisan key:generate
```

For simple testing you could just go to the folder and type `php artisan serve`

There is also a multi-arch Docker which supports x86-64, armhf and arm64, instructions on how to use them at

- https://hub.docker.com/r/linuxserver/heimdall/

## Updating
To update your instance, simply clone this repository or download the zip/tar file with the new version and copy it over the old installation.

**If you use a reverse proxy:** Heimdall no longer trusts proxies on private addresses by default. If your proxy handles HTTPS and connects to Heimdall over plain HTTP, set `TRUSTED_PROXIES` when you update, otherwise the browser blocks Heimdall's styles and scripts, and forms and redirects, such as the one to the login page, go to a plain HTTP address. See [Trusted proxies](#trusted-proxies). Your existing `.env` is not changed by an update, so a comment in it may still describe the former default.

## Quick launcher
Press `Cmd+K` (`Ctrl+K` on Windows and Linux) on any page to open a quick launcher that finds any of your apps, pinned or not. Use the arrow keys and `Enter` to open one, or `Esc` to close it. Apps you open most recently are listed first (this history is kept in your browser, so it isn't shared between devices). If a default search provider is set for the homepage search, the launcher offers a web search for anything it can't find. On touch devices a search button in the bottom left corner opens it.

## Backup and restore
On the Settings page, Export asks what to export: data only, as `HeimdallExport.json` (your apps, their tags, and whether and where they are pinned), or data and icons, as `HeimdallExport.zip` (the same data plus every icon your apps use). Import, next to it, accepts either file and shows what it found before anything is imported.

## Search Providers
v2.3.0 added the ability for users to customise the search options.

Options are stored in `/storage/app/searchproviders.yaml` (`/config/www/searchproviders.yaml` on docker installs), feel free to rearrange the options, add new ones, delete ones you don't use, etc.

Consider contributing to https://github.com/linuxserver/Heimdall/discussions/categories/search-providers to help others add new ones.

The item at the top of the list `Tiles` allows you to search for apps on your dashboard by name, this can be helpful when you have lots of icons.

## New background image not being set
If you are using the docker image or a default php install you may find images over 2MB won't get set as the background image, you just need to change the `upload_max_filesize` in the php.ini.

If you are using the linuxserver.io docker image simply edit `/path/to/config/php/php-local.ini` and add `upload_max_filesize = 30M` to the end.

## Docker and enhanced apps
If you are running the docker and the EnhancedApps you are using are also in dockers, you may need to use the docker networking addresses to communicate with them.

You can do this by using `http(s)://docker_name:port` in the config section. Instead of the name you can use the internal docker ip, this usually starts with `172.`

## Languages
The app has been translated into several languages; however, the quality of the translations could benefit from some work. If you would like to improve them, or help with other translations, they are stored in `/resources/lang/`.

To create a new language translation, make a new folder with the ISO 3166-1 alpha-2 code as the name, copy `app.php` from `/resources/lang/en/app.php` into your new folder and replace the English strings.

When you are finished, create a pull request.

Currently added languages are

- Breton
- Chinese
- Danish
- Dutch
- English
- Finnish
- French
- German
- Greek
- Hungarian
- Italian
- Japanese
- Korean
- Lombard
- Norwegian
- Polish
- Portuguese
- Russian
- Slovenian
- Spanish
- Swedish
- Turkish

## Web Server Configuration

### Apache
A `.htaccess` file ships with the app, however, a lot of apache installations disallow `.htaccess` files by default.
You will notice this due to some links not working like `/settings`.
In addition mod-rewrite needs to be enabled if it isn't already.

#### Fixes & work around options
##### - Apache global allow .htaccess
Find the `AllowOverride None` line in your apache configuration and change this to `AllowOverride All`

##### - Apache vhost configuration allow .htaccess
In the apache vhost configuration in the `<Directory />` block add `AllowOverride All`

##### - Add .htaccess content in apache configuration
You can add the full `.htaccess` into your apache configuration, this way you do not need to allow `.htaccess` files.
You can even shorten the content of the `.htaccess` when inserting it into the apache configuration to:
```
Options +FollowSymLinks
RewriteEngine On

RewriteCond %{REQUEST_FILENAME} !-d
RewriteCond %{REQUEST_FILENAME} !-f
RewriteRule ^ index.php [L]
```
#### More info
More info about `AllowOverride` can be found here:
https://httpd.apache.org/docs/2.4/mod/core.html#allowoverride



### Nginx
If you are using Nginx, the following directive in your site configuration will direct all requests to the `index.php` front controller:

```
location / {
    try_files $uri $uri/ /index.php?$query_string;
}
```
Someone was using the same Nginx setup to both run this and reverse proxy Plex. Plex is served from `/web` so their location was interfering with the `/webfonts`.

Therefore, if your fonts aren't showing because you have a location for `/web`, add the following:
```
location /webfonts {
    try_files $uri $uri/;
}
```
If there are any other locations that might interfere with any of the folders in the `/public` folder, you might have to do the same for those as well, however it's a super fringe case.

### Reverse proxy
If you'd like to reverse proxy this app, we recommend using our letsencrypt/nginx docker image: [SWAG - Secure Web Application Gateway](https://hub.docker.com/r/linuxserver/swag)
You can either reverse proxy from the root location, or from a subdomain (subfolder method is currently not supported). For HTTPS proxy, use the HTTPS port of Heimdall webserver. If you use the HTTP port, as in the example below, set `TRUSTED_PROXIES`, otherwise pages load without styles and scripts. See [Trusted proxies](#trusted-proxies). You can add security through `.htpasswd`

```
location / {
    auth_basic "Restricted";
    auth_basic_user_file /config/nginx/.htpasswd;
    include /config/nginx/proxy.conf;
    proxy_set_header X-Forwarded-Proto https;
    proxy_pass http://heimdall;
}
```

### Trusted proxies
A reverse proxy tells Heimdall the visitor's address and whether they use HTTPS in the `X-Forwarded-For`, `X-Forwarded-Proto` and `X-Forwarded-Port` headers. Anyone can send these headers, so Heimdall only believes them from the addresses in `TRUSTED_PROXIES`. By default that is nobody.

You need to set it if your proxy handles HTTPS and connects to Heimdall over plain HTTP. This includes setups with `FORCE_HTTPS=true`: pages load there without it, but the login cookies lose their `Secure` flag. Setting `APP_URL` to an `https://` address is not enough.

You also need it if visitors use a port other than 80 or 443 that Heimdall only learns from `X-Forwarded-Port`, because it is neither in `APP_URL` nor in the `Host` header the proxy sends. Links lose the port without it.

In other cases, such as a proxy that connects to Heimdall's own HTTPS port, links work without it. Heimdall then takes the proxy's address for the visitor's, so everyone behind the proxy shares one limit of 30 requests a minute for `/health`.

Set it to the address Heimdall sees the proxy connect from, as a comma-separated list of IP addresses or ranges such as `172.30.0.0/24`. Container and host names do not work, and neither do netmasks such as `/255.255.255.0`. In `.env`, write the list without spaces or put it in quotes.

- Proxy in a container on the same Docker network: the address of that container, or the range of the network. `docker network inspect <network>` shows both.
- Proxy on another machine: the address of that machine.
- Proxy and Heimdall on the same machine, both without Docker: `127.0.0.1`, or `::1` if the proxy connects over IPv6.
- Heimdall in a container, and a proxy that connects to its published port from the same machine: usually the gateway of Heimdall's Docker network, which is the first address of its range, such as `172.30.0.1`. Other visitors can arrive from that address too, so publish the port on `127.0.0.1` only.

If your proxy handles HTTPS, connects over plain HTTP and is missing from `TRUSTED_PROXIES`, Heimdall shows a notice at the top of the page, which tells the admin the address the request came from. There is no notice with `FORCE_HTTPS=true`, or if the proxy does not send `X-Forwarded-Proto`. If Heimdall sends you to an `http://` address that does not open, open `/login` on the `https://` address instead. The notice there leaves out the address the request came from.

If you are not sure, open Heimdall through the proxy and look at the web server's access log (`/config/log/nginx/access.log` in the docker image). Each line starts with the address to use.

An example for a proxy container in the same Docker network, with a fixed address so that it stays the same:

```yaml
services:
  heimdall:
    image: lscr.io/linuxserver/heimdall:latest
    environment:
      - TRUSTED_PROXIES=172.30.0.200
    networks:
      - proxy

  swag:
    image: lscr.io/linuxserver/swag:latest
    networks:
      proxy:
        ipv4_address: 172.30.0.200

networks:
  proxy:
    ipam:
      config:
        - subnet: 172.30.0.0/24
```

You can set it as an environment variable of the container, as above, or in `.env` (`/config/www/.env` in the docker image). If you cached the configuration with `php artisan config:cache`, a value in `.env` is not read until you run `php artisan config:clear`.

`*` trusts whatever address connects to Heimdall directly. That is only the last proxy: if there is another one in front of it, list the addresses of both instead, otherwise Heimdall takes the first proxy's address for the visitor's. In a list with other entries `*` is ignored.

`TRUSTED_PROXIES=192.168.0.0/16,172.16.0.0/12,10.0.0.0/8,127.0.0.1` brings back the former default. With this or `*`, anyone who reaches Heimdall from a trusted address without passing the proxy can choose the address and scheme Heimdall sees. With the former default, visitors on a private address can also choose their address through a proxy that adds to the `X-Forwarded-For` header it receives, as SWAG does.

### Self-signed certificates and local CAs
Per default Heimdall uses the standard certificate bundle file (`ca-certificates.crt`) to verify HTTPS sites and will ignore additional certificates placed in `/etc/ssl/certs`. If you wish to use enhanced apps with HTTPS sites that use a self-signed certificate or certs signed with your own local CA, you can override the default bundle:

- Create a unified certificate `.pem` file that contains all CAs and certificates that Heimdall has to verify. For example, if you use both LetsEncrypt and a local CA for your internal apps, concatenate the LetsEncrypt intermediate CA (export via browser) and your local CA `cert.pem` (or any number of self-signed certs) into one `heimdall.pem` file.
- Place the `heimdall.pem` into the container (if you use Docker), for example by placing it in the path that you mapped to `/config`. Make sure that the Heimdall user has read access (`chmod a+r`).
- Set the `openssl.cafile` setting in `/config/php/php-local.ini` to your cert bundle:

```
# /config/php/php-local.ini
openssl.cafile = /config/heimdall.pem
```

Restart the container and the Enhanced apps should now be able to access your local HTTP websites. This configuration will survive updating or recreating the Heimdall container.

## Allow Internal IP Requests

By default, Heimdall blocks requests to private or reserved IP addresses to mitigate potential security risks such as Server-Side Request Forgery (SSRF). This applies to every URL a user supplies that Heimdall fetches server-side: the website lookup used by the add-item form and icon URLs. The check runs on the initial URL and again on every redirect it returns, so a public address cannot bounce the request to an internal one. You can enable access to internal IPs by setting the `ALLOW_INTERNAL_REQUESTS` environment variable in your `.env` file.

The certificate of an `https` address is checked for these requests. It is not when `ALLOW_INTERNAL_REQUESTS` is `true`, or when *Skip TLS Verification* is on in the settings.

### Steps to Enable Internal IP Requests
1. Open your `.env` file located in the root directory of your Heimdall installation.
2. Add the following line:
   ```env
   ALLOW_INTERNAL_REQUESTS=true
   ```
   Setting this to `true` allows Heimdall to make requests to internal IP addresses (e.g., `192.168.x.x`, `10.x.x.x`, `127.0.0.1`).

3. Save the file and clear the Laravel configuration cache:
   ```bash
   php artisan config:clear
   ```

4. Restart your web server or development server:
   ```bash
   php artisan serve
   ```

### Default Behavior
If the `ALLOW_INTERNAL_REQUESTS` variable is not set or is set to `false`, Heimdall will block requests to private or reserved IP addresses and return a `403 Forbidden` error. Addresses in `100.64.0.0/10`, which Tailscale uses, are not blocked, except for the metadata address of Alibaba Cloud (`100.100.100.200`).

### Important Notes
- Enabling internal IP requests may expose your application to SSRF risks if your Heimdall instance is accessible from the internet. Ensure your instance is properly secured and not publicly accessible.
- Use this feature only if you trust the internal network and understand the security implications.

## Block Internal App Requests

`ALLOW_INTERNAL_REQUESTS` is not about Enhanced apps. Those usually run on your own network, so by default they can use private, LAN, loopback and Docker addresses. Link-local addresses (`169.254.0.0/16`, `fe80::/10`) and the metadata addresses of the large cloud providers, such as `fd00:ec2::254` and `100.100.100.200`, are always refused, also when a redirect leads there. With rootless Podman, `host.containers.internal` can be a link-local address (`169.254.1.2`): use the LAN address of the host for apps that run on it.

If all your Enhanced apps are on public addresses, you can refuse the private ones for apps as well:

```env
BLOCK_INTERNAL_APP_REQUESTS=true
```

Apps on your network then no longer show live stats, and testing their configuration says that the request was blocked.

A few apps have HTTP code of their own, which these checks do not cover.

When Heimdall uses a proxy (`HTTPS_PROXY` and the like), the proxy decides which address a name has. Heimdall can then only check the addresses it finds for that name itself. With `BLOCK_INTERNAL_APP_REQUESTS=true` it refuses a name it finds no address for.

## Running offline
The apps list is hosted on github, you have a couple of options if you want to run without a connection to the outside world:
1) Clone the repository and host it yourself, look at the .github actions file to see how to generate the apps list.
2) Download the apps list and store it as a JSON accessible to Heimdall named `list.json`

With both options all you need to do is add the following to your `.env`
`APP_SOURCE=http://localhost/` Where `http://localhost/` is the path to the apps list without the name of the file, so if your file is stored at `https://heimdall.local/list.json` you would put `APP_SOURCE=https://heimdall.local/`

Heimdall checks the certificate of an `https` source, and only follows its redirects to other `https` addresses. If yours is self-signed, turn on "Skip TLS Verification" in the settings of the admin, the first user, then press "Update Apps List" in the application list. The setting of any other user does not count for the apps list, as its apps run for everyone.

## Support
https://discord.gg/CCjHKn4 or through GitHub issues

## Donate
If you would like to show your appreciation, feel free to use the link below.

[![PayPal](https://heimdall.site/img/paypaldonate.svg)](https://www.paypal.me/heimdall)

## Credits
- PHP Framework - [Laravel](https://laravel.com/)
- Icons - [FontAwesome 5](https://fontawesome.com/)
- JavaScript - [jQuery](https://jquery.com/)
- Colour picker - [Huebee](http://huebee.buzz/)
- Background image - [pexels](https://www.pexels.com)
- Trianglify library - [Trianglify](https://github.com/qrohlf/trianglify)
- Everyone at Linuxserver.io that has helped with the app and let's not forget IronicBadger for the following question that started it all:
```
You know, I would love something like this landing page for all my servers' apps
that gives me the ability to pin favourites
and / or search
@Stark @Kode do either of you think you'd be able to rustle something like this up?
```

## License

This app is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
