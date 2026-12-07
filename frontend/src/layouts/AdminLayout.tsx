import { useState } from "react";
import type { ReactNode } from "react";
import {
  Bell,
  ChevronDown,
  Menu,
  PanelLeft,
  TrendingUp,
  UserRound,
  X,
} from "lucide-react";
import { Link, NavLink } from "react-router";
import { Button } from "@/components/ui/button";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import {
  Sheet,
  SheetClose,
  SheetContent,
  SheetTitle,
  SheetTrigger,
} from "@/components/ui/sheet";
import { PreferenceMenus } from "@/components/shared/PreferenceMenus";
import { Breadcrumbs } from "@/components/shared/admin-components";
import { visibleNavigation } from "@/app/navigation";
import { usePreferences } from "@/providers/preferences-context";
import type { MessageKey } from "@/locales/admin";
import { authMessages } from "@/features/admin/auth/messages";
import { safeAuthError } from "@/features/admin/auth/errors";

type LayoutProps = {
  base: string;
  current: MessageKey;
  grants: ReadonlySet<string>;
  children: ReactNode;
  identity?: { name: string; role: string };
  onLogout?: () => Promise<void>;
};

export function AdminLayout({
  base,
  current,
  grants,
  children,
  identity,
  onLogout,
}: LayoutProps) {
  const { t, language } = usePreferences();
  const [compact, setCompact] = useState(false);
  const [drawer, setDrawer] = useState(false);
  const [logoutError, setLogoutError] = useState("");
  const [signingOut, setSigningOut] = useState(false);
  const m = authMessages(language);
  const [closed, setClosed] = useState<ReadonlySet<string>>(new Set());
  const groups = visibleNavigation(grants);
  const activeGroup = groups.find((group) =>
    group.items.some((item) => item.id === current),
  )?.id;

  function toggleGroup(id: string) {
    setClosed((old) => {
      const next = new Set(old);
      if (next.has(id)) next.delete(id);
      else next.add(id);
      return next;
    });
  }

  function navigation(isCompact: boolean, prefix: string) {
    return (
      <nav aria-label={t("navigation")} className="side-nav">
        {groups.map((group) => {
          const expanded = isCompact || !closed.has(group.id);
          const id = `${prefix}-${group.id}`;
          return (
            <div className="nav-group" key={group.id}>
              {!isCompact && (
                <button
                  className="nav-heading"
                  type="button"
                  aria-expanded={expanded}
                  aria-controls={id}
                  onClick={() => toggleGroup(group.id)}
                >
                  {t(group.id)}
                  <ChevronDown
                    size={13}
                    className={expanded ? "" : "-rotate-90 rtl:rotate-90"}
                  />
                </button>
              )}
              <div id={id} hidden={!expanded}>
                {group.items.map(({ id, icon: Icon }) => (
                  <NavLink
                    key={id}
                    end
                    to={`${base}/${base === '/admin' ? ({ appeals: 'account-appeals', 'marketplace-products': 'marketplace/products', purchases: 'marketplace/purchases' } as Record<string, string>)[id] ?? id : id}`}
                    title={t(id)}
                    aria-label={t(id)}
                    onClick={() => setDrawer(false)}
                    className="nav-link"
                  >
                    <Icon size={17} aria-hidden="true" />
                    {!isCompact && <span>{t(id)}</span>}
                  </NavLink>
                ))}
              </div>
            </div>
          );
        })}
      </nav>
    );
  }

  function branding(isCompact: boolean) {
    return (
      <Link
        className="branding"
        to={`${base}/dashboard`}
        aria-label={t("brand")}
        onClick={() => setDrawer(false)}
      >
        <span className="brand-mark">
          <TrendingUp size={23} aria-hidden="true" />
        </span>
        {!isCompact && (
          <span>
            <strong>{t("brand")}</strong>
            <small>{t("workspace")}</small>
          </span>
        )}
      </Link>
    );
  }

  return (
    <div className={`admin-shell ${compact ? "is-compact" : ""}`}>
      <a className="skip-link" href="#main-content">
        {t("skip")}
      </a>
      <aside className="desktop-sidebar" id="desktop-navigation">
        {branding(compact)}
        {navigation(compact, "desktop")}
        {!compact && (
          <div className="sidebar-footer">
            <span />
            {identity ? identity.role : t("previewHint")}
          </div>
        )}
      </aside>
      <div className="min-w-0">
        <header className="admin-header">
          <div className="flex min-w-0 items-center gap-3">
            <Button
              className="desktop-toggle"
              variant="ghost"
              size="icon"
              aria-controls="desktop-navigation"
              aria-expanded={!compact}
              aria-label={t("toggleSidebar")}
              onClick={() => setCompact(!compact)}
            >
              <PanelLeft className="rtl:scale-x-[-1]" />
            </Button>
            <Sheet open={drawer} onOpenChange={setDrawer}>
              <SheetTrigger
                render={
                  <Button
                    className="mobile-toggle"
                    variant="ghost"
                    size="icon"
                    aria-label={t("navigation")}
                  />
                }
              >
                <Menu />
              </SheetTrigger>
              <SheetContent
                side={language === "ar" ? "right" : "left"}
                showCloseButton={false}
                className="gap-0"
              >
                <SheetTitle className="sr-only">{t("navigation")}</SheetTitle>
                {branding(false)}
                <SheetClose
                  render={
                    <Button
                      className="absolute end-3 top-5"
                      size="icon"
                      variant="ghost"
                      aria-label={t("close")}
                    />
                  }
                >
                  <X />
                </SheetClose>
                {navigation(false, "mobile")}
              </SheetContent>
            </Sheet>
            <Breadcrumbs
              root={t("administration")}
              group={activeGroup && t(activeGroup)}
              current={t(current)}
              label={t("navigation")}
            />
          </div>
          <div className="flex shrink-0 items-center gap-1">
            <PreferenceMenus />
            {grants.has("notifications.view") && (
              <Button
                variant="ghost"
                size="icon"
                title={t("notifications")}
                aria-label={t("notifications")}
                render={<Link to={`${base}/notifications`} />}
                nativeButton={false}
              >
                <Bell />
              </Button>
            )}
            <DropdownMenu>
              <DropdownMenuTrigger
                render={
                  <Button
                    className="account-trigger"
                    variant="ghost"
                    size="icon"
                    aria-label={t("account")}
                    title={t("account")}
                  />
                }
              >
                <UserRound />
              </DropdownMenuTrigger>
              <DropdownMenuContent align="end">
                {identity ? (
                  <>
                    <div className="max-w-64 break-words px-2 py-2 text-sm">
                      <strong>{identity.name}</strong>
                      <p>{identity.role}</p>
                    </div>
                    {(grants.has("auth.sessions.view") ||
                      grants.has("auth.2fa.status")) && (
                      <DropdownMenuItem
                        render={<Link to="/admin/account-security" />}
                      >
                        {m.security}
                      </DropdownMenuItem>
                    )}
                    <DropdownMenuItem
                      disabled={signingOut}
                      onClick={async () => {
                        setSigningOut(true);
                        setLogoutError("");
                        try {
                          await onLogout?.();
                        } catch (error) {
                          setLogoutError(safeAuthError(error, language));
                        } finally {
                          setSigningOut(false);
                        }
                      }}
                    >
                      {m.logout}
                    </DropdownMenuItem>
                  </>
                ) : (
                  <DropdownMenuItem render={<Link to="/admin/login" />}>
                    {t("login")}
                  </DropdownMenuItem>
                )}
              </DropdownMenuContent>
            </DropdownMenu>
          </div>
        </header>
        <main id="main-content" tabIndex={-1} className="main-content">
          {logoutError && (
            <p role="alert" className="mb-4 text-destructive">
              {logoutError}
            </p>
          )}
          {children}
        </main>
        <footer className="admin-footer">{t("footer")}</footer>
      </div>
    </div>
  );
}
