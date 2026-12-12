import sys
import matplotlib
matplotlib.use("Agg")
import matplotlib.pyplot as plt
from matplotlib.patches import Patch

out = sys.argv[1]
BEFORE, AFTER = "#eb6834", "#257de0"   # validated pair (slots 2/1), light surface
INK, INK2, GRID, AXIS = "#191919", "#666666", "#e7e7e7", "#c2c2c2"
plt.rcParams.update({"font.family": "DejaVu Sans", "font.size": 10, "text.color": INK,
                     "axes.labelcolor": INK2, "xtick.color": INK2, "ytick.color": INK2})

panels = [
    ("Security probe — attacks that succeeded", "count (of 7 cross-tenant / escalation probes)",
     ["Attacks\nsucceeding"], [7], [0]),
    ("Test suite", "tests passing",
     ["Tests"], [9], [45]),
    ("Response / query time at scale (5k orgs, 50k contacts)", "milliseconds (lower is better)",
     ["/contacts/create\n(p50 response)", "/contacts\n(p50 response)", "Contacts page\nSQL query", "Search, no match\n(SQL) — regression"],
     [28.43, 7.35, 4.84, 17.44], [3.71, 3.84, 0.14, 32.14]),
]

fig, axes = plt.subplots(1, 3, figsize=(13, 4.6), gridspec_kw={"width_ratios": [1, 1, 2.2]})
fig.patch.set_facecolor("#ffffff")
for ax, (title, xlabel, labels, before, after) in zip(axes, panels):
    n = len(labels)
    h = 0.36
    ys = list(range(n))
    b = ax.barh([y - h / 2 - 0.01 for y in ys], before, height=h, color=BEFORE, edgecolor="#ffffff", linewidth=2)
    a = ax.barh([y + h / 2 + 0.01 for y in ys], after, height=h, color=AFTER, edgecolor="#ffffff", linewidth=2)
    vmax = max(before + after)
    for bars, vals in ((b, before), (a, after)):
        for rect, v in zip(bars, vals):
            ax.text(rect.get_width() + vmax * 0.02, rect.get_y() + rect.get_height() / 2,
                    f"{v:g}", va="center", ha="left", color=INK, fontsize=9)
    ax.set_yticks(ys)
    ax.set_yticklabels(labels)
    ax.invert_yaxis()
    ax.set_xlim(0, vmax * 1.22)
    ax.set_title(title, loc="left", fontsize=10.5, color=INK, pad=10)
    ax.set_xlabel(xlabel, fontsize=9)
    ax.grid(axis="x", color=GRID, linewidth=0.8)
    ax.set_axisbelow(True)
    for s in ("top", "right", "left"):
        ax.spines[s].set_visible(False)
    ax.spines["bottom"].set_color(AXIS)
    ax.tick_params(axis="y", length=0)

fig.legend(handles=[Patch(color=BEFORE, label="Before (audit branch)"), Patch(color=AFTER, label="After (fix/audit-top-5)")],
           loc="upper right", frameon=False, ncol=2, fontsize=9.5)
fig.suptitle("TrialLarvelWithAI — before vs after the 5 fixes", x=0.01, ha="left", fontsize=13, color=INK, y=0.99)
fig.tight_layout(rect=(0, 0, 1, 0.93))
fig.savefig(out, dpi=150, facecolor="#ffffff")
print("wrote", out)
