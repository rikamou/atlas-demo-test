import { test } from "node:test";
import assert from "node:assert/strict";
import { PassThrough } from "node:stream";
import { greeting, run } from "../src/greet.js";

test("greeting greets by name", () => {
  assert.equal(greeting("Ada"), "Hello, Ada!");
  assert.equal(greeting("  Ada  "), "Hello, Ada!");
});

test("greeting falls back for empty names", () => {
  assert.equal(greeting(""), "Hello, stranger!");
  assert.equal(greeting("   "), "Hello, stranger!");
});

async function runWith(text) {
  const input = new PassThrough();
  const output = new PassThrough();
  let written = "";
  output.on("data", (chunk) => { written += chunk; });

  const done = run({ input, output });
  input.end(text);
  await done;
  await new Promise((resolve) => setImmediate(resolve));
  return written;
}

const ADDRESS_PROMPT = "What is your home address? ";
const ADDRESS_REPLY = "Got it, your home address is 1 Main St.\n";

test("run asks for a name, greets the user, then asks for a location and home address", async () => {
  const written = await runWith("Grace\nLondon\n1 Main St\n");
  assert.equal(
    written,
    "What is your name? Hello, Grace!\n" +
      "Whats your location? Thanks, Grace! You are in London.\n" +
      ADDRESS_PROMPT + ADDRESS_REPLY,
  );
});

test("run keeps asking until a non-empty name is given", async () => {
  const written = await runWith("\n   \nGrace\nLondon\n1 Main St\n");
  assert.equal(
    written,
    "What is your name? What is your name? What is your name? Hello, Grace!\n" +
      "Whats your location? Thanks, Grace! You are in London.\n" +
      ADDRESS_PROMPT + ADDRESS_REPLY,
  );
});

test("run keeps asking until a non-empty location is given", async () => {
  const written = await runWith("Grace\n\n  \nLondon\n1 Main St\n");
  assert.equal(
    written,
    "What is your name? Hello, Grace!\n" +
      "Whats your location? Whats your location? Whats your location? " +
      "Thanks, Grace! You are in London.\n" +
      ADDRESS_PROMPT + ADDRESS_REPLY,
  );
});

test("run keeps asking until a non-empty home address is given", async () => {
  const written = await runWith("Grace\nLondon\n\n   \n  1 Main St  \n");
  assert.equal(
    written,
    "What is your name? Hello, Grace!\n" +
      "Whats your location? Thanks, Grace! You are in London.\n" +
      ADDRESS_PROMPT + ADDRESS_PROMPT + ADDRESS_PROMPT + ADDRESS_REPLY,
  );
});

test("run does not greet when input ends without a name", async () => {
  const written = await runWith("\n\n");
  assert.equal(written, "What is your name? What is your name? What is your name? ");
});

test("run stops after the location prompt when input ends", async () => {
  const written = await runWith("Grace\n");
  assert.equal(written, "What is your name? Hello, Grace!\nWhats your location? ");
});

test("run stops after the home address prompt when input ends", async () => {
  const written = await runWith("Grace\nLondon\n");
  assert.equal(
    written,
    "What is your name? Hello, Grace!\n" +
      "Whats your location? Thanks, Grace! You are in London.\n" +
      ADDRESS_PROMPT,
  );
});
