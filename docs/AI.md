# AI design

## Rules for the AI
1. **No cheating.** Bots receive `Game::botView()`: their own hole cards, the board, stacks, positions, public betting history and opponents' *public* statistics. They never read other players' hole cards or the deck. The deck is shuffled with `random_int`; difficulty never alters card distribution.
2. **Difficulty = decision quality.** It scales (a) the chance of a plain mistake, (b) the noise on strength estimates and (c) which reasoning tools are available.

## The gradient (`Bot::LV`)
`[mistake probability, estimate noise]`: 1 `[.28,.32]` · 2 `[.21,.26]` · 3 `[.15,.20]` · 4 `[.11,.16]` · 5 `[.08,.12]` · 6 `[.05,.09]` · 7 `[.03,.06]` · 8 `[.015,.04]` · 9 `[.006,.02]` · 10 `[0,0]`.
A "plain mistake" is a random legal action (folding a good hand, calling too much, a random-size raise). Personalities add their own flaws on top at low levels (`sloppy`).

| Levels | Engine |
|---|---|
| 1–3 | `Bot::preflop` (Chen score) + `heuristic` (hand category) |
| 4–6 | + Monte Carlo equity (`Equity`), pot odds, position; from 5 reads raisers' ranges, from 6 narrows ranges by postflop aggression |
| 7–9 | `xPre` / `xPost`: percentile ranges by position, 3-bet/4-bet, push/fold under 12bb, board texture, c-bets, semi-bluffs, traps, blocker bluffs, SPR and commitment, MDF-style defence, opponent modelling (VPIP / PFR / AF / fold rates) |
| 10 | `Solver` postflop, `xPre` with a neutral profile preflop |

## Level 10: `src/AI/Solver.php`
1. **Combos.** All two-card combinations not blocked by our cards or the board (≈ 1,000).
2. **Strength per street.** For each street played, the exact percentile of every combo on that street's board, plus a small draw bonus.
3. **Bayesian range tracking.** Each opponent starts uniform. For every public action in `botView['acts']` (preflop: open / 3-bet / call / check by position; postflop: bet or raise by size, call, check) the weight of each combo is multiplied by a likelihood: a pot-size bet keeps strong hands and a few bluffs, a check removes some very strong hands, a call keeps medium hands.
4. **Equity.** Against the weighted ranges: exact on the river heads-up, importance-sampled Monte Carlo otherwise (time-boxed).
5. **EV maximisation.** Candidates: fold, call/check, raise to 0.33 / 0.66 / 1.0 / 1.5 pot (and a shove when short).
   `EV(raise) = foldEq·pot + (1−foldEq)·(equityWhenCalled·finalPot − invested)`, where `foldEq` blends minimum defence frequency with the opponent's observed fold rate and `equityWhenCalled` is measured against only the top MDF share of their range. The highest EV wins, deterministically.
6. **Machine behaviour.** All level-10 bots use `Profiles::robot()`: no personality, no tilt, no tells (`mood` is always neutral), robotic dialogue, display name `Unit-NN`.

If the solver ever throws, `Bot::decide` records it in `Bot::$errors` (the tests fail on this) and falls back to the level-9 engine for that decision.

## Verification
`tests/reference/solver_model.py` is an independent model of the same equations and checks the design on concrete spots: nuts bet for value, ace-high folds to a pot bet from a triple-barrel range, a medium pair continues against a small bet, and the range posterior concentrates on strong hands. `tests/run.php` simulates full games at every level and fails on any bot error.

## Tuning
Edit `Bot::LV` for the gradient, the likelihood constants in `Solver` for how literally it reads actions, and `Profiles` for characters.
