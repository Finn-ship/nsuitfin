"""JSON adapter between Nsuitfin exercise data and FinanceToolkit ratio models."""

from __future__ import annotations

import json
import math
import sys
from datetime import date, timedelta
from pathlib import Path
from typing import Any, Callable

import pandas as pd

ROOT = Path(__file__).resolve().parent.parent
sys.path.insert(0, str(ROOT / "services" / "FinanceToolkit"))

from financetoolkit.ratios import (  # noqa: E402
    efficiency_model,
    liquidity_model,
    profitability_model,
    solvency_model,
)


LABELS = {
    "rentabilite": "Rentabilité",
    "liquidite": "Liquidité",
    "efficacite": "Efficacité",
    "endettement": "Endettement",
}


def _source(exercises: list[dict[str, Any]], code: str) -> pd.Series:
    values: dict[int, float] = {}
    for exercise in exercises:
        raw_value = exercise.get("data", {}).get(code)
        try:
            values[int(exercise["id"])] = float(raw_value)
        except (TypeError, ValueError):
            values[int(exercise["id"])] = float("nan")
    return pd.Series(values, dtype="float64")


def _average_source(exercises: list[dict[str, Any]], code: str) -> pd.Series:
    ending_values = _source(exercises, code)
    averages = pd.Series(float("nan"), index=ending_values.index, dtype="float64")
    ordered = sorted(exercises, key=lambda exercise: (exercise["end_date"], int(exercise["id"])))

    for previous, current in zip(ordered, ordered[1:]):
        try:
            previous_end = date.fromisoformat(previous["end_date"])
            current_start = date.fromisoformat(current["start_date"])
        except (TypeError, ValueError):
            continue
        if previous_end + timedelta(days=1) != current_start:
            continue

        previous_id = int(previous["id"])
        current_id = int(current["id"])
        previous_value = ending_values.loc[previous_id]
        current_value = ending_values.loc[current_id]
        if pd.notna(previous_value) and pd.notna(current_value):
            averages.loc[current_id] = (previous_value + current_value) / 2

    return averages


def _serialize_metric(
    exercises: list[dict[str, Any]],
    key: str,
    label: str,
    unit: str,
    calculate: Callable[[], pd.Series],
) -> dict[str, Any]:
    try:
        calculated = calculate()
    except (KeyError, TypeError, ValueError, ZeroDivisionError):
        calculated = pd.Series(float("nan"), index=[int(exercise["id"]) for exercise in exercises])

    values: dict[str, float | None] = {}
    for exercise in exercises:
        exercise_id = int(exercise["id"])
        try:
            value = float(calculated.loc[exercise_id])
            if not math.isfinite(value):
                values[str(exercise_id)] = None
            else:
                values[str(exercise_id)] = value * 100 if unit == "percent" else value
        except (KeyError, TypeError, ValueError):
            values[str(exercise_id)] = None

    return {"key": key, "label": label, "unit": unit, "values": values}


def _metric(
    exercises: list[dict[str, Any]],
    key: str,
    label: str,
    unit: str,
    function: Callable[..., pd.Series],
    *sources: pd.Series,
) -> dict[str, Any]:
    return _serialize_metric(exercises, key, label, unit, lambda: function(*sources))


def _metrics_for(code: str, exercises: list[dict[str, Any]]) -> list[dict[str, Any]]:
    source = lambda rubric: _source(exercises, rubric)
    metrics: list[dict[str, Any]]

    if code == "rentabilite":
        revenue = source("R1")
        operating_income = source("R6")
        net_income = source("R9")
        average_assets = _average_source(exercises, "B1")
        average_equity = _average_source(exercises, "B11")
        metrics = [
            _metric(exercises, "gross_margin", "Marge brute", "percent", profitability_model.get_gross_margin, revenue, source("R2")),
            _metric(exercises, "operating_margin", "Marge d’exploitation", "percent", profitability_model.get_operating_margin, operating_income, revenue),
            _metric(exercises, "ebitda_margin", "Marge EBITDA", "percent", profitability_model.get_ebitda_margin, operating_income, source("F6"), revenue),
            _metric(exercises, "net_profit_margin", "Marge nette", "percent", profitability_model.get_net_profit_margin, net_income, revenue),
            _metric(exercises, "return_on_assets", "Rentabilité des actifs (ROA)", "percent", profitability_model.get_return_on_assets, net_income, average_assets),
            _metric(exercises, "return_on_equity", "Rentabilité des capitaux propres (ROE)", "percent", profitability_model.get_return_on_equity, net_income, average_equity),
        ]
    elif code == "liquidite":
        metrics = [
            _metric(exercises, "current_ratio", "Ratio de liquidité générale", "ratio", liquidity_model.get_current_ratio, source("B2"), source("B8")),
            _metric(exercises, "quick_ratio", "Ratio de liquidité réduite", "ratio", liquidity_model.get_quick_ratio, source("B3"), source("B15"), source("B4"), source("B8")),
            _metric(exercises, "cash_ratio", "Ratio de trésorerie", "ratio", liquidity_model.get_cash_ratio, source("B3"), source("B15"), source("B8")),
        ]
    elif code == "efficacite":
        metrics = [
            _metric(exercises, "asset_turnover", "Rotation des actifs", "ratio", efficiency_model.get_asset_turnover_ratio, source("R1"), _average_source(exercises, "B1")),
            _metric(exercises, "inventory_turnover", "Rotation des stocks", "ratio", efficiency_model.get_inventory_turnover_ratio, source("R2"), _average_source(exercises, "B5")),
            _metric(exercises, "sga_to_revenue", "Frais commerciaux et administratifs / chiffre d’affaires", "percent", efficiency_model.get_sga_to_revenue_ratio, source("R10"), source("R1")),
        ]
    elif code == "endettement":
        metrics = [
            _metric(exercises, "debt_to_assets", "Dettes / actif total", "percent", solvency_model.get_debt_to_assets_ratio, source("B18"), source("B1")),
            _metric(exercises, "debt_to_equity", "Dettes / capitaux propres", "ratio", solvency_model.get_debt_to_equity_ratio, source("B18"), source("B11")),
            _metric(exercises, "equity_multiplier", "Levier financier (multiplicateur des capitaux propres)", "ratio", solvency_model.get_equity_multiplier, _average_source(exercises, "B1"), _average_source(exercises, "B11")),
        ]
    else:
        metrics = []

    return metrics


def main() -> None:
    request = json.load(sys.stdin)
    exercises = request["exercises"]
    analyses = request["analyses"]
    response = {
        "analyses": [
            {
                "id": int(analysis["id"]),
                "code": analysis["code"],
                "label": LABELS.get(analysis["code"], analysis["code"].capitalize()),
                "metrics": _metrics_for(analysis["code"], exercises),
            }
            for analysis in analyses
        ]
    }
    json.dump(response, sys.stdout, allow_nan=False)


if __name__ == "__main__":
    main()
