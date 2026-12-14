// slugify turns text into a URL-friendly slug.
export function slugify(s) {
  return s.toLowerCase().trim().replace(/[^a-z0-9]+/g, "-")
    .replace(/^-+|-+$/g, "");
}
