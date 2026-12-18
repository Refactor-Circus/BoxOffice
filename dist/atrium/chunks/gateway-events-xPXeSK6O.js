import { n as e, r as t, t as n } from "./useBoxOfficeList-C4koGbwd.js";
import { n as r, t as i } from "./useBoxOfficeWrite-BXs12sxj.js";
import { d as a, i as o, l as s, r as c, t as l } from "./BoxOfficeStatusBadge-CANRCCE7.js";
import { UButton as u, UDashboardNavbar as d, UDashboardPanel as f, UEmpty as p, UForm as m, UFormField as h, UInput as g, UTable as _ } from "@refactor-circus/atrium/ui";
import { computed as v, createBlock as y, createCommentVNode as b, createElementBlock as x, createElementVNode as S, createTextVNode as C, createVNode as w, defineComponent as T, openBlock as E, ref as D, toDisplayString as O, unref as k, withCtx as A } from "vue";
import { AtriumIntegrationScreen as j, AtriumSelect as M, useHead as N } from "@refactor-circus/atrium";
import { useI18n as P } from "vue-i18n";
// src/components/BoxOfficeGatewayEvents.vue?vue&type=script&setup=true&lang.ts
var F = {
	class: "flex flex-col gap-4",
	"data-testid": "box-office-gateway-events"
}, I = { class: "mt-field-label flex gap-2" }, L = { class: "flex flex-col gap-1" }, R = {
	key: 0,
	class: "text-xs text-muted"
}, z = { class: "flex flex-col" }, B = {
	key: 0,
	class: "text-xs text-muted"
}, V = /* @__PURE__ */ T({
	__name: "BoxOfficeGatewayEvents",
	setup(d) {
		let { t: f, locale: T } = P(), j = e({
			filters: {
				status: "",
				category: "",
				gateway: ""
			},
			syncQuery: !0,
			fetch: (e, t, r, i) => e.GET("/gateway-events", { params: { query: {
				per_page: i,
				status: n(t.status),
				category: n(t.category),
				gateway: n(t.gateway),
				...r > 1 ? { page: r } : {}
			} } })
		}), { filters: N } = j, V = i(), H = D(null), U = D(null), W = v(() => o.map((e) => ({
			value: e,
			label: f(`box-office.status.event.${e}`)
		}))), G = v(() => c.map((e) => ({
			value: e,
			label: f(`box-office.category.${e}`)
		}))), K = v(() => [
			{
				id: "status",
				header: f("box-office.events.status")
			},
			{
				id: "category",
				header: f("box-office.events.category")
			},
			{
				id: "gateway",
				header: f("box-office.events.gateway")
			},
			{
				id: "type",
				header: f("box-office.events.event")
			},
			{
				id: "received",
				header: f("box-office.events.received")
			},
			{
				id: "actions",
				header: f("box-office.events.actions")
			}
		]);
		function q(e) {
			return s.includes(e.status);
		}
		async function J(e) {
			H.value = null;
			let t = j.client;
			if (!t) return;
			U.value = e.id;
			let n = await V.run((n, r) => t.POST("/gateway-events/{event}/replay", {
				params: {
					path: { event: e.id },
					header: { "Idempotency-Key": r }
				},
				body: { ...n }
			}));
			if (U.value = null, n) {
				let t = V.data.value?.data?.status ?? null;
				H.value = f("box-office.events.replayed", {
					event: e.type,
					status: t === null ? "" : f(`box-office.status.event.${t}`, t)
				}), await j.load();
			}
		}
		return j.load(), (e, n) => {
			let i = M, o = h, s = g, c = u, d = m, v = p, D = _;
			return E(), x("div", F, [
				k(j).forbidden.value ? b("", !0) : (E(), y(d, {
					key: 0,
					state: k(N),
					role: "search",
					"aria-label": k(f)("box-office.events.filters"),
					class: "grid items-start gap-3 sm:grid-cols-4",
					"data-testid": "box-office-filters",
					onSubmit: k(j).applyFilters
				}, {
					default: A(() => [
						w(o, {
							label: k(f)("box-office.events.status"),
							name: "status"
						}, {
							default: A(() => [w(i, {
								modelValue: k(N).status,
								"onUpdate:modelValue": n[0] ||= (e) => k(N).status = e,
								items: k(W),
								blank: k(f)("box-office.any_status"),
								class: "w-full",
								"data-testid": "box-office-filter-status"
							}, null, 8, [
								"modelValue",
								"items",
								"blank"
							])]),
							_: 1
						}, 8, ["label"]),
						w(o, {
							label: k(f)("box-office.events.category"),
							name: "category"
						}, {
							default: A(() => [w(i, {
								modelValue: k(N).category,
								"onUpdate:modelValue": n[1] ||= (e) => k(N).category = e,
								items: k(G),
								blank: k(f)("box-office.any_category"),
								class: "w-full",
								"data-testid": "box-office-filter-category"
							}, null, 8, [
								"modelValue",
								"items",
								"blank"
							])]),
							_: 1
						}, 8, ["label"]),
						w(o, {
							label: k(f)("box-office.events.gateway"),
							name: "gateway"
						}, {
							default: A(() => [w(s, {
								modelValue: k(N).gateway,
								"onUpdate:modelValue": n[2] ||= (e) => k(N).gateway = e,
								class: "w-full",
								"data-testid": "box-office-filter-gateway"
							}, null, 8, ["modelValue"])]),
							_: 1
						}, 8, ["label"]),
						S("div", I, [w(c, {
							type: "submit",
							variant: "outline",
							icon: "i-lucide-search",
							label: k(f)("box-office.filter"),
							"data-testid": "box-office-filter"
						}, null, 8, ["label"]), w(c, {
							color: "neutral",
							variant: "ghost",
							icon: "i-lucide-x",
							label: k(f)("box-office.reset"),
							"data-testid": "box-office-reset",
							onClick: k(j).resetFilters
						}, null, 8, ["label", "onClick"])])
					]),
					_: 1
				}, 8, [
					"state",
					"aria-label",
					"onSubmit"
				])),
				w(r, {
					notice: k(H),
					message: k(V).message.value,
					forbidden: k(V).forbidden.value
				}, null, 8, [
					"notice",
					"message",
					"forbidden"
				]),
				w(t, {
					loaded: k(j).loaded.value,
					failed: k(j).failed.value,
					forbidden: k(j).forbidden.value,
					total: k(j).total.value,
					page: k(j).page.value,
					"per-page": k(j).perPage,
					"failed-title": k(f)("box-office.events.load_failed"),
					onRetry: k(j).load,
					onPage: k(j).goTo
				}, {
					default: A(() => [w(D, {
						data: k(j).rows.value,
						columns: k(K),
						caption: k(f)("box-office.events.title"),
						class: "rounded-md border border-default",
						"data-testid": "box-office-events-table"
					}, {
						empty: A(() => [w(v, {
							icon: "i-lucide-inbox",
							title: k(f)("box-office.events.none"),
							variant: "naked",
							"data-testid": "box-office-no-events"
						}, null, 8, ["title"])]),
						"status-cell": A(({ row: e }) => [S("span", L, [w(l, {
							kind: "event",
							status: e.original.status
						}, null, 8, ["status"]), e.original.error_code ? (E(), x("span", R, O(e.original.error_code), 1)) : b("", !0)])]),
						"category-cell": A(({ row: e }) => [C(O(k(f)(`box-office.category.${e.original.category}`, e.original.category)), 1)]),
						"gateway-cell": A(({ row: e }) => [C(O(e.original.gateway), 1)]),
						"type-cell": A(({ row: e }) => [S("span", z, [S("span", null, O(e.original.type), 1), e.original.merchant_reference ? (E(), x("span", B, O(e.original.merchant_reference), 1)) : b("", !0)])]),
						"received-cell": A(({ row: e }) => [C(O(k(a)(e.original.created_at, k(T))), 1)]),
						"actions-cell": A(({ row: e }) => [q(e.original) ? (E(), y(c, {
							key: 0,
							size: "xs",
							variant: "outline",
							icon: "i-lucide-rotate-cw",
							label: k(f)("box-office.events.replay"),
							"aria-label": k(f)("box-office.events.replay_named", {
								event: e.original.type,
								id: e.original.id
							}),
							loading: k(U) === e.original.id,
							"data-testid": "box-office-event-replay",
							onClick: (t) => J(e.original)
						}, null, 8, [
							"label",
							"aria-label",
							"loading",
							"onClick"
						])) : b("", !0)]),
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
				])
			]);
		};
	}
}), H = /* @__PURE__ */ T({
	__name: "gateway-events",
	setup(e) {
		let { t } = P();
		return N({ title: () => t("box-office.events.title") }), (e, n) => {
			let r = d, i = j, a = f;
			return E(), y(a, null, {
				header: A(() => [w(r, { title: k(t)("box-office.events.title") }, null, 8, ["title"])]),
				body: A(() => [w(i, { "screen-key": "box-office.gateway-events" }, {
					default: A(() => [w(V)]),
					_: 1
				})]),
				_: 1
			});
		};
	}
});
export { H as default };
