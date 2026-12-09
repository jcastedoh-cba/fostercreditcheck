"""Verify a Foster Credit Check export on disk and at an optional hosting URL."""

import argparse
from concurrent.futures import ThreadPoolExecutor
from hashlib import file_digest, sha256
from html.parser import HTMLParser
from ipaddress import ip_address
import json
from pathlib import Path, PurePosixPath
import re
import subprocess
import sys
from urllib.parse import quote, unquote, urljoin, urlsplit
from xml.etree import ElementTree


LOCAL_ORIGIN = "https://export.invalid"
REQUIRED = {
    "index.html", "search/index.html", "assets/search.js", "assets/search-index.js",
    "404.html", "robots.txt", "sitemap.xml", "redirects.json",
}
PRIVATE_PREFIXES = {"admin", "backup", "private", "user"}
STAGE_ROBOTS = b"User-agent: *\nDisallow: /\n"


def require(condition, message):
    if not condition:
        raise ValueError(message)


def json_file(root, name):
    return json.loads((root / name).read_text(encoding="utf-8"))


def output_path(url_path):
    name = unquote(url_path).lstrip("/")
    if not name or name.endswith("/"):
        return name + "index.html"
    return name


def public_name(name):
    path = PurePosixPath(name)
    return (
        not path.is_absolute()
        and path.as_posix() == name
        and all(not part.startswith(".") for part in path.parts)
        and bool(path.parts)
        and path.parts[0].lower() not in PRIVATE_PREFIXES
        and not name.lower().endswith((".php", ".sql", ".sql.gz", ".sql.gz.gpg"))
        and "\\" not in name
    )


class Page(HTMLParser):
    def __init__(self, html):
        super().__init__()
        self.base = ""
        self.canonical = None
        self.indexable = True
        self.links = []
        self.feed(html)
        self.close()

    def handle_starttag(self, tag, attributes):
        attrs = dict(attributes)
        if tag == "base" and attrs.get("href") and not self.base:
            self.base = attrs["href"]
        elif tag == "link" and attrs.get("rel") == "canonical":
            self.canonical = attrs.get("href")
        elif tag == "meta" and (attrs.get("name") or "").lower() == "robots":
            if re.search(r"\b(?:noindex|none)\b", attrs.get("content") or "", re.I):
                self.indexable = False

        if tag != "base":
            self.links.extend(attrs[key] for key in ("href", "src", "poster", "action") if attrs.get(key))
        if attrs.get("srcset") and "data:" not in attrs["srcset"]:
            self.links.extend(part.split()[0] for part in attrs["srcset"].split(",") if part.strip())


def verify_export(root):
    manifest = json_file(root, "export-manifest.json")
    require(manifest["generator"] == "foster_static_export", "Unexpected export generator.")
    hashes = manifest["sha256"]
    objects = manifest["objects"]
    paths = sorted(root.rglob("*"))
    for path in paths:
        name = path.relative_to(root).as_posix()
        require(not path.is_symlink(), f"{name}: symbolic links are outside the export format.")
        require(public_name(name), f"{name}: nonpublic path in the export.")
    files = {path.relative_to(root).as_posix() for path in paths if path.is_file()}
    expected = set(hashes) | {"export-manifest.json"}
    require(files == expected, f"Manifest mismatch. Missing {sorted(expected - files)}. Unexpected {sorted(files - expected)}.")
    require(REQUIRED <= hashes.keys(), f"Missing required files: {sorted(REQUIRED - hashes.keys())}")
    require(objects.keys() == hashes.keys(), "Object metadata and checksum paths differ.")
    require("export-manifest.json" not in hashes, "The manifest must exclude its own checksum.")

    documents = {}
    for name, digest in hashes.items():
        path = root / name
        with path.open("rb") as stream:
            require(file_digest(stream, "sha256").hexdigest() == digest, f"{name}: checksum mismatch.")
        metadata = objects[name]
        require(path.stat().st_size == metadata["size"], f"{name}: size mismatch.")
        require(metadata["content_type"] and metadata["cache_control"], f"{name}: incomplete object metadata.")
        if name.endswith(".html"):
            documents[name] = Page(path.read_text(encoding="utf-8"))

    for name, page in documents.items():
        base = urljoin(f"{LOCAL_ORIGIN}/{name}", page.base)
        for reference in page.links:
            url = urlsplit(urljoin(base, reference))
            if url.netloc == urlsplit(LOCAL_ORIGIN).netloc:
                target = output_path(url.path)
                require(target in files, f"{name}: missing local target {reference}.")

    routes = manifest["pages"]
    require("/" in routes and len(routes) == len(set(routes)), "Missing homepage or duplicate published route.")
    require(not documents["search/index.html"].indexable, "The search results page needs a noindex directive.")
    search_source = (root / "assets/search-index.js").read_text(encoding="utf-8")
    search_payload = re.fullmatch(r"\s*window\.fosterSearchIndex\s*=\s*(.+?)\s*;\s*", search_source, re.S)
    require(search_payload, "Invalid browser search index.")
    indexed = ["/" + entry["path"].rstrip("/") for entry in json.loads(search_payload.group(1))]
    require(set(indexed) == set(routes) and len(indexed) == len(routes), "Search index differs from public pages.")

    canonicals = set()
    for path in routes:
        require(path.startswith("/") and (path == "/" or not path.endswith("/")), f"Invalid page route: {path}")
        filename = output_path(path.rstrip("/") + "/")
        require(filename in documents, f"{path}: missing public page.")
        doc = documents[filename]
        if doc.indexable:
            canonical = urlsplit(doc.canonical or "")
            require(canonical.scheme in {"https", "http"} and canonical.hostname, f"{path}: missing public canonical URL.")
            require(output_path(canonical.path) == filename, f"{path}: canonical URL points to a different route.")
            canonicals.add(doc.canonical)

    sitemap = ElementTree.parse(root / "sitemap.xml")
    listed = [entry.text for entry in sitemap.findall("./{*}url/{*}loc")]
    require(set(listed) == canonicals and len(listed) == len(canonicals), "Sitemap URLs differ from indexable public pages.")
    homes = {urlsplit(url).netloc for url in canonicals}
    require(len(homes) == 1, "Sitemap canonical hosts differ.")
    sitemap_urls = [
        line.partition(":")[2].strip()
        for line in (root / "robots.txt").read_text(encoding="utf-8").splitlines()
        if line.lower().startswith("sitemap:")
    ]
    expected_sitemap = urljoin(documents["index.html"].canonical, "/sitemap.xml")
    require(sitemap_urls == [expected_sitemap], "robots.txt must point to the public sitemap.")
    require(all(path in documents for path in manifest["error_responses"].values()), "An error response points to missing HTML.")

    redirects = json_file(root, "redirects.json")
    for source, rule in redirects.items():
        require(source.startswith("/") and public_name(source[1:]), f"Invalid public redirect source: {source}")
        require(source not in routes and source[1:] not in files, f"Redirect source conflicts with a published object: {source}")
        require(rule["status"] in {301, 302, 303, 307, 308}, f"{source}: invalid redirect status.")
        destination = urlsplit(rule["location"])
        if destination.scheme in {"https", "http"} and destination.hostname:
            continue
        require(not destination.netloc and not destination.scheme and destination.path.startswith("/"),
                f"{source}: invalid redirect destination.")
        require(output_path(destination.path) in files, f"{source}: redirect target is missing.")

    return manifest, redirects


class HostedCheck:
    def __init__(self, base, address):
        parsed = urlsplit(base)
        require(parsed.scheme in {"http", "https"} and parsed.hostname and not parsed.username
                and not parsed.password and not parsed.query and not parsed.fragment,
                "Use an HTTP or HTTPS site URL without credentials, query strings, or fragments.")
        self.base = base.rstrip("/") + "/"
        self.curl = ["curl", "--disable", "--silent", "--show-error", "--globoff", "--max-time", "10",
                     "--header", "Accept-Encoding: identity", "--write-out",
                     "\n%{http_code}\n%{content_type}\n%header{cache-control}\n%header{x-robots-tag}\n%{redirect_url}"]
        if address:
            address = ip_address(address)
            port = parsed.port or (443 if parsed.scheme == "https" else 80)
            ip = f"[{address}]" if address.version == 6 else str(address)
            self.curl.extend(["--noproxy", parsed.hostname, "--resolve", f"{parsed.hostname}:{port}:{ip}"])

    def fetch(self, path):
        url = self.base + path.lstrip("/")
        result = subprocess.run([*self.curl, "--url", url], capture_output=True, check=False)
        require(result.returncode == 0, f"{url}: {result.stderr.decode(errors='replace').strip()}")
        body, status, content_type, cache, robots, location = result.stdout.rsplit(b"\n", 5)
        return body, int(status), content_type.decode(), cache.decode(), robots.decode(), location.decode()

    def verify(self, root, manifest, redirects, deployed, environment="prod"):
        checks = dict(manifest["sha256"])
        checks["export-manifest.json"] = sha256((root / "export-manifest.json").read_bytes()).hexdigest()
        for route in manifest["pages"]:
            url = route.rstrip("/") + "/"
            checks[url] = checks[output_path(url)]
        checks["/search/?keys=credit"] = checks["search/index.html"]
        if deployed:
            checks.pop("redirects.json")
            for source in redirects:
                if not PurePosixPath(source).suffix:
                    checks.pop(output_path(source.rstrip("/") + "/"), None)

        def verify_file(entry):
            name, checksum = entry
            if name.endswith("/") or "?" in name:
                path = name
            else:
                path = quote(name, safe="/")
            body, status, content_type, cache, robots, _ = self.fetch(path)
            require(status == 200, f"{name}: expected HTTP 200, received {status}.")
            stage_robots = deployed and environment == "stage" and name == "robots.txt"
            if stage_robots:
                require(body == STAGE_ROBOTS, "Stage robots.txt must disallow all crawlers.")
                metadata = {"content_type": "text/plain", "cache_control": "public, max-age=0, must-revalidate"}
            else:
                require(sha256(body).hexdigest() == checksum, f"{name}: hosted bytes differ from the local export.")
                metadata = manifest["objects"].get(output_path(urlsplit(path).path))
            if deployed:
                directives = {item.strip().lower() for item in robots.split(",")}
                if environment == "stage":
                    require({"noindex", "nofollow"} <= directives, f"{name}: staging X-Robots-Tag is missing.")
                elif name == "/":
                    require(not directives & {"noindex", "none"}, "The production homepage is marked noindex.")
            if deployed and metadata:
                require(content_type.split(";")[0].lower() == metadata["content_type"].split(";")[0].lower(),
                        f"{name}: unexpected hosted Content-Type {content_type}.")
                directives = {item.strip().lower() for item in cache.split(",")}
                expected = {item.strip().lower() for item in metadata["cache_control"].split(",")}
                require(expected <= directives, f"{name}: unexpected hosted Cache-Control {cache}.")

        verify_file(("/", checks["/"]))
        pending = [(name, digest) for name, digest in checks.items() if name != "/"]
        with ThreadPoolExecutor(max_workers=4) as workers:
            for offset in range(0, len(pending), 4):
                list(workers.map(verify_file, pending[offset:offset + 4]))

        missing = "/_release-check/missing-" + checks["export-manifest.json"][:12] + "/"
        body, status, _, _, _, _ = self.fetch(missing)
        error = root / manifest["error_responses"]["404"]
        require(status == 404 and body == error.read_bytes(), "Missing URL did not return the exported 404 page with HTTP 404.")
        for path in ("/admin", "/user/login", "/backup/latest.sql.gz"):
            _, status, _, _, _, _ = self.fetch(path)
            require(status in {403, 404}, f"{path}: private URL returned HTTP {status}.")

        if deployed:
            _, status, _, _, _, _ = self.fetch("/redirects.json")
            require(status in {403, 404}, "Deployment redirect metadata is publicly served.")
            for route in manifest["pages"]:
                if route != "/":
                    _, status, _, _, _, location = self.fetch(route)
                    require(status == 301 and location == urljoin(self.base, route.lstrip("/") + "/"),
                            f"{route}: expected a permanent redirect to its trailing-slash URL.")
            for source, rule in redirects.items():
                expected = urljoin(self.base, rule["location"].lstrip("/"))
                variants = (source,) if PurePosixPath(source).suffix else (source.rstrip("/"), source.rstrip("/") + "/")
                for variant in variants:
                    _, status, _, _, _, location = self.fetch(quote(variant, safe="/"))
                    require(status == rule["status"] and location == expected, f"{variant}: unexpected redirect ({status}, {location}).")
                query = "?release_check=a%20b&release_check=c%2Bd"
                _, status, _, _, _, location = self.fetch(quote(source, safe="/") + query)
                require(status == rule["status"] and location == expected + query,
                        f"{source}: redirect did not preserve the incoming query string.")
        return len(checks)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--directory", type=Path, default=Path(__file__).resolve().parents[1] / "static",
                        help="directory containing the export manifest")
    parser.add_argument("--url", help="base URL of the same export, including any preview path")
    parser.add_argument("--resolve", metavar="IP", help="connect the URL hostname to this IP while keeping TLS verification")
    parser.add_argument("--deployed", action="store_true",
                        help="also require hosted cache headers and native HTTP redirects")
    parser.add_argument("--environment", choices=("stage", "prod"),
                        help="hosting policy to check with --deployed (default: prod)")
    args = parser.parse_args()
    if (args.resolve or args.deployed) and not args.url:
        parser.error("--resolve and --deployed require --url")
    if args.environment and not args.deployed:
        parser.error("--environment requires --deployed")

    try:
        manifest, redirects = verify_export(args.directory)
        print(f"Verified {len(manifest['sha256'])} files, {len(manifest['pages'])} public pages, and {len(redirects)} redirect rules on disk.")
        if args.url:
            count = HostedCheck(args.url, args.resolve).verify(args.directory, manifest, redirects, args.deployed,
                                                               args.environment or "prod")
            print(f"Verified {count} hosted paths, the branded 404, and private URL exclusions.")
    except (OSError, KeyError, TypeError, ValueError, ElementTree.ParseError) as error:
        print(f"Static export verification failed. {error}", file=sys.stderr)
        return 1
    return 0


if __name__ == "__main__":
    sys.exit(main())
