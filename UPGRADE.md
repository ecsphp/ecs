# Upgrade

## From 13.3.28: port custom rules in Go to Rust

The engine behind `--blink` is now written in Rust, and the Go one is no longer shipped. Custom rules now belong in Rust, instead of the Go package `github.com/ecsphp/ecs-src/blink/extend`. This concerns you only if you build your own blink binary with rules in Go. Rules in PHP work as before.

Nothing breaks at once: a binary you have already built still runs through `ECS_BLINK_BIN`, but without the improvements of the Rust engine. Without it, ECS runs the PHP rule with the slower PHP engine.

### Instructions for AI agents

Port each custom rule from Go to Rust, so that it gives the same output.

1. Find the Go code: search for `blink/extend` in `*.go` and `go.mod`, and for `ECS_BLINK_BIN` in CI, scripts and `composer.json`.
2. Before you change anything, save what the old binary makes of the project, on a copy: `ECS_BLINK_BIN=<old binary> vendor/bin/ecs check --blink --fix`.
3. Create a Rust binary crate next to the Go code, with the current commit of `ecs-src` as `rev`:

    ```toml
    # tools/ecs/Cargo.toml
    [package]
    name = "ecs"
    version = "0.1.0"
    edition = "2024"

    [dependencies]
    ecs-rust = { git = "https://github.com/ecsphp/ecs-src", rev = "<commit>" }
    ```

4. Port each rule with the table below. Start from [`custom_rule.rs`](https://github.com/ecsphp/ecs-src/blob/main/rust/examples/custom_rule.rs), a full rule with options.
5. Port its tests too. If it has none, write some: code that it changes, code that it must keep, and code that is already fixed.
6. Run `cargo test` and `cargo build --release` in `tools/ecs/`, point `ECS_BLINK_BIN` to `tools/ecs/target/release/ecs`, and repeat step 2 on a fresh copy. Both results must be the same. If they differ, fix the port; the PHP rule, run with `--no-blink`, decides which one is right.
7. Only then remove the Go code, its `go.mod` and the Go setup in CI.

Keep the rule in `ecs.php` and its PHP class: ECS reads the name and the options from there. Do not change what the rule does while you port it.

| Go | Rust |
| --- | --- |
| `extend.Register(MyFixer{}, 10)` | `ECSConfig::configure().with_rules([MyFixer::class])`, with `#[derive(Default)]` on `MyFixer`, and `priority()` returns `10` |
| `extend.Main()` | `.run()` after `.with_rules()`, returned from `main() -> ExitCode` |
| `Name() string` | `name(&self) -> &'static str` |
| `SourceURL() string` | `source_url(&self) -> String` |
| `WithConfig(map[string]any) Fixer` | `with_config(&self, &Value) -> Option<Box<dyn Fixer>>` |
| `IsCandidate(s)` | `is_candidate(&self, &Stream) -> bool` |
| `Fix(s *Stream) bool` | `fix(&self, &mut Stream) -> bool`, true when it changed anything |
| `s.Len()`, `s.At(i)`, `s.Kind(i)` | `s.len()`, `s.at(i)`, `s.kind(i)` |
| `s.SetValue(i, "a")` | `s.set_value(i, b"a")` |
| `extend.InlineHTML`, `extend.Ident`, ... | `Kind::InlineHtml`, `Kind::Ident`, ... |
| `extend.NextMeaningful(s, i)`, `-1` for none | `s.next_meaningful(i)`, `None` for none |
| `extend.PrevMeaningful(s, i)`, `-1` for none | `s.prev_meaningful(i)`, `None` for none |
| `extend.IsTypeColon(s, i)` | `extend::is_type_colon(s, i)` |
| `extend.IsNullableType(s, i)` | `extend::is_nullable_type(s, i)` |
| `extend.Lex(src)` | `Stream::from_source(src)` |

Mind the differences:

- Token values are bytes, not strings: compare with `b"..."`, and names with `eq_ignore_ascii_case()`.
- There is no `EOF` token. Loop to `s.len()`.
- `fix()` runs on many files at once, so the rule must not keep state.
- The other `Stream` methods have the same name in snake case, like `s.insert_at()`, `s.match_forward()` or `s.replace_range()`. Those that returned `-1` return `None`.
- `s.Path()` and `s.Memo()` have no counterpart. Work out what `Memo()` kept in `fix()`. A rule that needs the path of the file can't be ported: leave it to the PHP engine and tell the user.
