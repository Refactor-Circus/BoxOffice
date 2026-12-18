import { t as e } from "./BoxOfficeApprovalDialog-CIMT4P52.js";
import { n as t, r as n, t as r } from "./useBoxOfficeList-C4koGbwd.js";
import { n as i, t as a } from "./useBoxOfficeWrite-BXs12sxj.js";
import { t as o } from "./BoxOfficeStatusBadge-CANRCCE7.js";
import { UButton as s, UDashboardNavbar as c, UDashboardPanel as l, UEmpty as u, UForm as d, UFormField as f, UInput as p, UTable as m } from "@refactor-circus/atrium/ui";
import { computed as h, createBlock as g, createElementBlock as _, createElementVNode as v, createTextVNode as y, createVNode as b, defineComponent as x, openBlock as S, ref as C, toDisplayString as w, unref as T, withCtx as E } from "vue";
import { AtriumIntegrationScreen as D, useHead as O } from "@refactor-circus/atrium";
import { useI18n as k } from "vue-i18n";
// src/components/BoxOfficeMethods.vue?vue&type=script&setup=true&lang.ts
var A = {
	class: "flex flex-col gap-4",
	"data-testid": "box-office-methods"
}, j = { class: "mt-field-label flex gap-2" }, M = {
	class: "text-sm text-muted",
	role: "status",
	"data-testid": "box-office-methods-showing"
}, N = /* @__PURE__ */ x({
	__name: "BoxOfficeMethods",
	setup(c) {
		let { t: l } = k(), g = t({
			filters: {
				payer_type: "",
				payer_id: ""
			},
			syncQuery: !0,
			fetch: (e, t, n, i) => e.GET("/methods", { params: { query: {
				per_page: i,
				payer_type: r(t.payer_type),
				payer_id: r(t.payer_id),
				...n > 1 ? { page: n } : {}
			} } })
		}), { filters: x } = g, D = a(), O = C(null), N = h(() => g.applied.value.payer_type !== "" && g.applied.value.payer_id !== "" ? l("box-office.methods.of_payer", {
			type: g.applied.value.payer_type,
			id: g.applied.value.payer_id
		}) : l("box-office.methods.yours")), P = h(() => [
			{
				id: "brand",
				header: l("box-office.methods.brand")
			},
			{
				id: "last_four",
				header: l("box-office.methods.last_four")
			},
			{
				id: "expiry",
				header: l("box-office.methods.expiry")
			},
			{
				id: "type",
				header: l("box-office.methods.type")
			},
			{
				id: "status",
				header: l("box-office.methods.status")
			},
			{
				id: "actions",
				header: l("box-office.methods.actions")
			}
		]);
		function F(e) {
			return [e.brand ?? e.type, e.last_four ? `•••• ${e.last_four}` : null].filter(Boolean).join(" ");
		}
		function I(e) {
			return e.expiry_month !== null && e.expiry_year !== null ? `${String(e.expiry_month).padStart(2, "0")}/${e.expiry_year}` : "";
		}
		async function L(e) {
			O.value = null;
			let t = g.client;
			t && window.confirm(l("box-office.methods.remove_confirm", { method: F(e) })) && await D.run((n, r) => t.DELETE("/methods/{method}", {
				params: {
					path: { method: e.id },
					header: { "Idempotency-Key": r }
				},
				...Object.keys(n).length > 0 ? { body: n } : {}
			})) && (O.value = l("box-office.methods.removed", { method: F(e) }), await g.load());
		}
		return g.load(), (t, r) => {
			let a = p, c = f, h = s, C = d, k = u, R = m;
			return S(), _("div", A, [
				b(C, {
					state: T(x),
					role: "search",
					"aria-label": T(l)("box-office.methods.payer_label"),
					class: "grid items-start gap-3 sm:grid-cols-3",
					"data-testid": "box-office-payer-form",
					onSubmit: T(g).applyFilters
				}, {
					default: E(() => [
						b(c, {
							label: T(l)("box-office.methods.payer_type"),
							name: "payer_type",
							hint: T(l)("box-office.methods.payer_hint")
						}, {
							default: E(() => [b(a, {
								modelValue: T(x).payer_type,
								"onUpdate:modelValue": r[0] ||= (e) => T(x).payer_type = e,
								class: "w-full",
								"data-testid": "box-office-payer-type"
							}, null, 8, ["modelValue"])]),
							_: 1
						}, 8, ["label", "hint"]),
						b(c, {
							label: T(l)("box-office.methods.payer_id"),
							name: "payer_id"
						}, {
							default: E(() => [b(a, {
								modelValue: T(x).payer_id,
								"onUpdate:modelValue": r[1] ||= (e) => T(x).payer_id = e,
								class: "w-full",
								"data-testid": "box-office-payer-id"
							}, null, 8, ["modelValue"])]),
							_: 1
						}, 8, ["label"]),
						v("div", j, [b(h, {
							type: "submit",
							variant: "outline",
							icon: "i-lucide-search",
							label: T(l)("box-office.methods.show_payer"),
							"data-testid": "box-office-payer-show"
						}, null, 8, ["label"]), b(h, {
							color: "neutral",
							variant: "ghost",
							icon: "i-lucide-x",
							label: T(l)("box-office.methods.show_yours"),
							"data-testid": "box-office-payer-reset",
							onClick: T(g).resetFilters
						}, null, 8, ["label", "onClick"])])
					]),
					_: 1
				}, 8, [
					"state",
					"aria-label",
					"onSubmit"
				]),
				v("p", M, w(T(N)), 1),
				b(i, {
					notice: T(O),
					message: T(D).message.value,
					forbidden: T(D).forbidden.value
				}, null, 8, [
					"notice",
					"message",
					"forbidden"
				]),
				b(n, {
					loaded: T(g).loaded.value,
					failed: T(g).failed.value,
					forbidden: T(g).forbidden.value,
					total: T(g).total.value,
					page: T(g).page.value,
					"per-page": T(g).perPage,
					"failed-title": T(l)("box-office.methods.load_failed"),
					onRetry: T(g).load,
					onPage: T(g).goTo
				}, {
					default: E(() => [b(R, {
						data: T(g).rows.value,
						columns: T(P),
						caption: T(l)("box-office.methods.title"),
						class: "rounded-md border border-default",
						"data-testid": "box-office-methods-table"
					}, {
						empty: E(() => [b(k, {
							icon: "i-lucide-wallet",
							title: T(l)("box-office.methods.none"),
							variant: "naked",
							"data-testid": "box-office-no-methods"
						}, null, 8, ["title"])]),
						"brand-cell": E(({ row: e }) => [y(w(e.original.brand ?? e.original.bank_name ?? ""), 1)]),
						"last_four-cell": E(({ row: e }) => [y(w(e.original.last_four ?? ""), 1)]),
						"expiry-cell": E(({ row: e }) => [y(w(I(e.original)), 1)]),
						"type-cell": E(({ row: e }) => [y(w(e.original.type), 1)]),
						"status-cell": E(({ row: e }) => [b(o, {
							kind: "method",
							status: e.original.disabled ? "disabled" : "active"
						}, null, 8, ["status"])]),
						"actions-cell": E(({ row: e }) => [b(h, {
							size: "xs",
							color: "error",
							variant: "ghost",
							icon: "i-lucide-trash",
							label: T(l)("box-office.methods.remove"),
							"aria-label": T(l)("box-office.methods.remove_named", { method: F(e.original) }),
							loading: T(D).busy.value,
							"data-testid": "box-office-method-remove",
							onClick: (t) => L(e.original)
						}, null, 8, [
							"label",
							"aria-label",
							"loading",
							"onClick"
						])]),
						_: 1
					}, 8, [
						"data",
						"columns",
						"caption"
					])]),
					_: 1
				}, 8, [
					"loaded",
					"failed",
					"forbidden",
					"total",
					"page",
					"per-page",
					"failed-title",
					"onRetry",
					"onPage"
				]),
				b(e, { write: T(D) }, null, 8, ["write"])
			]);
		};
	}
}), P = /* @__PURE__ */ x({
	__name: "methods",
	setup(e) {
		let { t } = k();
		return O({ title: () => t("box-office.methods.title") }), (e, n) => {
			let r = c, i = D, a = l;
			return S(), g(a, null, {
				header: E(() => [b(r, { title: T(t)("box-office.methods.title") }, null, 8, ["title"])]),
				body: E(() => [b(i, { "screen-key": "box-office.methods" }, {
					default: E(() => [b(N)]),
					_: 1
				})]),
				_: 1
			});
		};
	}
});
export { P as default };
