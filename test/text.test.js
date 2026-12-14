import { test } from "node:test";
import assert from "node:assert/strict";
import { slugify } from "../src/text.js";

test("slugify lowercases and joins words with dashes", () => {
  assert.equal(slugify("Hello World"), "hello-world");
});

test("slugify strips leading and trailing dashes", () => {
  assert.equal(slugify("  Hi!  "), "hi");
  assert.equal(slugify("--a b--"), "a-b");
});
