const test = require("node:test");
const assert = require("node:assert/strict");
const express = require("express");
const nodemailer = require("nodemailer");

process.env.NODE_ENV = "test";
const config = require("../server/config");
const db = require("../server/db");

test("homepage enquiries are saved before notifying the team", async t => {
  Object.assign(config.smtp, { host: "smtp.example.com", user: "test", pass: "test", from: "test@example.com" });
  const rows = [], mails = [];
  t.mock.method(db, "query", async (sql, values) => {
    if (!sql.startsWith("INSERT INTO enquiries")) return { rows: [] };
    return { insertId: rows.push(values) };
  });
  t.mock.method(nodemailer, "createTransport", () => ({
    async sendMail(mail) {
      mails.push(mail);
      if (mails.length === 2) throw Object.assign(new Error("offline"), { code: "ETIMEDOUT" });
    }
  }));
  const server = express().use("/api", require("../server/routes/public")).listen(0, "127.0.0.1");
  t.after(() => server.close());
  await require("node:events").once(server, "listening");
  const post = async data => fetch(`http://127.0.0.1:${server.address().port}/api/enquiries`, {
    method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify(data)
  });
  const entry = { name: "Test", phone: "0000000000", email: "visitor@example.com", topic: "Buying a home", message: "Test message", consent: true };
  assert.equal((await post({ ...entry, consent: false })).status, 400);
  assert.equal((await post({ ...entry, website: "spam" })).status, 201);
  assert.equal(rows.length, 0);
  assert.equal(mails.length, 0);
  assert.equal((await post(entry)).status, 201);
  assert.equal(mails[0].to, "info@earthsar.in");
  assert.equal(mails[0].replyTo.address, entry.email);
  assert.match(mails[0].subject, /#1/);
  for (const field of rows[0]) assert.ok(mails[0].text.includes(field));
  const log = t.mock.method(console, "error", () => {});
  assert.equal((await post({ ...entry, email: "" })).status, 201);
  assert.equal(mails[1].replyTo, undefined);
  assert.equal(log.mock.calls[0].arguments[1].code, "ETIMEDOUT");
  config.smtp.host = "";
  assert.equal((await post(entry)).status, 201);
  assert.equal(rows.length, 3);
  assert.equal(mails.length, 2);
});
