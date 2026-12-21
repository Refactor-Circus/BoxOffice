import { m as e, n as t, p as n, y as r } from "./BoxOfficeStatusBadge-CANRCCE7.js";
import { UAlert as i } from "@refactor-circus/atrium/ui";
import { createBlock as a, createCommentVNode as o, createElementBlock as s, createElementVNode as c, defineComponent as l, openBlock as u, ref as d, shallowRef as f, unref as p } from "vue";
import { AtriumNoAccess as m } from "@refactor-circus/atrium";
import { useI18n as h } from "vue-i18n";
// src/components/BoxOfficeNotices.vue?vue&type=script&setup=true&lang.ts
var g = { class: "flex flex-col gap-2 empty:hidden" }, _ = {
	role: "status",
	"aria-live": "polite",
	"data-testid": "box-office-status-region"
}, v = {
	role: "alert",
	"data-testid": "box-office-alert-region"
}, y = /* @__PURE__ */ l({
	__name: "BoxOfficeNotices",
	props: {
		notice: {},
		message: {},
		forbidden: { type: Boolean }
	},
	setup(e) {
		let { t } = h();
		return (n, r) => {
			let l = i, d = m;
			return u(), s("div", g, [c("div", _, [e.notice ? (u(), a(l, {
				key: 0,
				color: "success",
				variant: "subtle",
				icon: "i-lucide-check",
				title: e.notice,
				"data-testid": "box-office-notice"
			}, null, 8, ["title"])) : o("", !0)]), c("div", v, [e.forbidden ? (u(), a(d, {
				key: 0,
				compact: "",
				description: p(t)("box-office.forbidden")
			}, null, 8, ["description"])) : o("", !0), e.message ? (u(), a(l, {
				key: 1,
				color: "error",
				variant: "subtle",
				icon: "i-lucide-circle-alert",
				title: e.message,
				"data-testid": "box-office-error"
			}, null, 8, ["title"])) : o("", !0)])]);
		};
	}
});
// src/components/useBoxOfficeWrite.ts
function b() {
	let i = d({}), a = d(null), o = d(!1), s = d(!1), c = f(null), l = f(null), u = d(null), p = d(!1), m = null;
	function h() {
		i.value = {}, a.value = null, o.value = !1, c.value = null, l.value = null, u.value = null, p.value = !1;
	}
	function g(e) {
		let t = m;
		m = null, l.value = null, t?.resolve(e);
	}
	async function _(e) {
		let d = m;
		if (!d) return;
		s.value = !0, u.value = null;
		let f;
		try {
			f = await d.send(e, d.key);
		} catch (e) {
			a.value = e instanceof Error ? e.message : String(e), g(!1);
			return;
		} finally {
			s.value = !1;
		}
		if (f.response.ok) {
			c.value = f.data ?? null, g(!0);
			return;
		}
		let h = f.response.status, _ = r(f.error);
		if (h === 403 && _.code === "approval_required" && _.approval) l.value = _.approval, p.value = e.resend === !0;
		else {
			if (l.value !== null) {
				let e = n(_.errors, "approval_code") ?? n(_.errors, "approval_id");
				if (t.includes(_.code) || e) {
					u.value = e ?? _.detail ?? _.title ?? _.code, p.value = !1;
					return;
				}
			}
			h === 403 ? o.value = !0 : h === 422 && Object.keys(_.errors).length > 0 ? i.value = _.errors : a.value = _.detail ?? _.title ?? `HTTP ${h}`, g(!1);
		}
	}
	function v(t) {
		return g(!1), h(), new Promise((n) => {
			m = {
				send: t,
				key: e(),
				resolve: n
			}, _({});
		});
	}
	async function y(e) {
		l.value && await _({
			approval_id: l.value.id,
			approval_code: e.trim()
		});
	}
	async function b() {
		l.value && await _({
			approval_id: l.value.id,
			resend: !0
		});
	}
	function x() {
		g(!1);
	}
	function S(e) {
		return n(i.value, e);
	}
	return {
		errors: i,
		message: a,
		forbidden: o,
		busy: s,
		data: c,
		approval: l,
		approvalAlert: u,
		resent: p,
		run: v,
		submit: y,
		resend: b,
		cancel: x,
		error: S,
		reset: h
	};
}
export { y as n, b as t };
