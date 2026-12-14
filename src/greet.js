// Console app that asks for your name and greets you.
// Run with: node src/greet.js
import { createInterface } from "node:readline/promises";
import { pathToFileURL } from "node:url";

// greeting builds the greeting message for a name.
export function greeting(name) {
  const trimmed = String(name ?? "").trim();
  return `Hello, ${trimmed || "stranger"}!`;
}

const NAME_PROMPT = "What is your name? ";
const LOCATION_PROMPT = "Whats your location? ";
const ADDRESS_PROMPT = "What is your home address? ";

// ask writes `prompt` and reads lines from `lines`, re-asking until a
// non-empty answer is given. Returns the trimmed answer, or undefined if
// input ends first.
async function ask(lines, output, prompt) {
  for (;;) {
    output.write(prompt);
    const { value, done } = await lines.next();
    if (done) return undefined;
    const answer = value.trim();
    if (answer) return answer;
  }
}

// run asks for a name on `input` (re-asking until a non-empty name is given),
// writes a greeting to `output`, then asks for a location and then a home
// address the same way.
// If input ends before an answer is given, the app stops.
export async function run({ input = process.stdin, output = process.stdout } = {}) {
  const rl = createInterface({ input, output, terminal: false });
  // Async iteration buffers lines, so input that arrives all at once is not lost.
  const lines = rl[Symbol.asyncIterator]();
  try {
    const name = await ask(lines, output, NAME_PROMPT);
    if (name === undefined) return;
    output.write(greeting(name) + "\n");

    const location = await ask(lines, output, LOCATION_PROMPT);
    if (location === undefined) return;
    output.write(`Thanks, ${name}! You are in ${location}.\n`);

    const address = await ask(lines, output, ADDRESS_PROMPT);
    if (address === undefined) return;
    output.write(`Got it, your home address is ${address}.\n`);
  } finally {
    rl.close();
  }
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  await run();
}
