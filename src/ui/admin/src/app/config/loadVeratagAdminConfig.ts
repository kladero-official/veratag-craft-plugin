export type VeratagAdminPage =
  | "general"
  | "disclosures"
  | "synchronization"
  | "settings";

export type VeratagAdminConfig = Readonly<{
  cmsDisplayName: string;
  artifactKind: string;
  currentPage: VeratagAdminPage;
  currentUserDisplayName: string;
  userLanguage: string;
  restApiBaseUrl: string;
  authHeader: Readonly<{ name: string; value: string }>;
  assetsBaseUrl: string;
  iconsBaseUrl: string;
  wordmarkUrl: string;
  channelDashboardUrl: string;
  settingsPageUrl: string;
  statusIcons: Readonly<{ success: string; failure: string }>;
  formIcons: Readonly<{
    selectChevron: string;
    server: string;
    userRound: string;
  }>;
}>;

declare global {
  interface Window {
    veratagAdminConfig?: unknown;
  }
}

export class UiBootstrapError extends Error {
  constructor(message: string) {
    super(message);
    this.name = "UiBootstrapError";
  }
}

function record(value: unknown, name: string): Record<string, unknown> {
  if (value === null || typeof value !== "object" || Array.isArray(value)) {
    throw new UiBootstrapError(`${name} must be an object.`);
  }
  return Object.fromEntries(Object.entries(value));
}

function field(value: Record<string, unknown>, name: string): string {
  if (typeof value[name] !== "string") {
    throw new UiBootstrapError(`${name} must be a string.`);
  }
  const text = value[name];
  if (typeof text !== "string") {
    throw new UiBootstrapError(`${name} must be a string.`);
  }
  return text;
}

function exact(
  value: Record<string, unknown>,
  keys: readonly string[],
  name: string,
): void {
  const actual = Object.keys(value).sort();
  const expected = [...keys].sort();
  if (
    actual.length !== expected.length ||
    actual.some((key, index) => key !== expected[index])
  ) {
    throw new UiBootstrapError(`${name} has unexpected or missing keys.`);
  }
}

let parsed: VeratagAdminConfig | undefined;

export function loadVeratagAdminConfig(): VeratagAdminConfig {
  if (parsed !== undefined) return parsed;
  const value = record(window.veratagAdminConfig, "veratagAdminConfig");
  exact(
    value,
    [
      "cmsDisplayName",
      "artifactKind",
      "currentPage",
      "currentUserDisplayName",
      "userLanguage",
      "restApiBaseUrl",
      "authHeader",
      "assetsBaseUrl",
      "iconsBaseUrl",
      "wordmarkUrl",
      "channelDashboardUrl",
      "settingsPageUrl",
      "statusIcons",
      "formIcons",
    ],
    "veratagAdminConfig",
  );
  const page = field(value, "currentPage");
  if (
    page !== "general" &&
    page !== "disclosures" &&
    page !== "synchronization" &&
    page !== "settings"
  ) {
    throw new UiBootstrapError("currentPage is invalid.");
  }
  const auth = record(value.authHeader, "authHeader");
  exact(auth, ["name", "value"], "authHeader");
  const headerName = field(auth, "name");
  if (headerName.toLowerCase() !== "x-csrf-token") {
    throw new UiBootstrapError(
      "An unsupported authentication header was supplied.",
    );
  }
  const status = record(value.statusIcons, "statusIcons");
  exact(status, ["success", "failure"], "statusIcons");
  const form = record(value.formIcons, "formIcons");
  exact(form, ["selectChevron", "server", "userRound"], "formIcons");
  parsed = {
    cmsDisplayName: field(value, "cmsDisplayName"),
    artifactKind: field(value, "artifactKind"),
    currentPage: page,
    currentUserDisplayName: field(value, "currentUserDisplayName"),
    userLanguage: field(value, "userLanguage"),
    restApiBaseUrl: field(value, "restApiBaseUrl"),
    authHeader: { name: headerName, value: field(auth, "value") },
    assetsBaseUrl: field(value, "assetsBaseUrl"),
    iconsBaseUrl: field(value, "iconsBaseUrl"),
    wordmarkUrl: field(value, "wordmarkUrl"),
    channelDashboardUrl: field(value, "channelDashboardUrl"),
    settingsPageUrl: field(value, "settingsPageUrl"),
    statusIcons: {
      success: field(status, "success"),
      failure: field(status, "failure"),
    },
    formIcons: {
      selectChevron: field(form, "selectChevron"),
      server: field(form, "server"),
      userRound: field(form, "userRound"),
    },
  };
  return parsed;
}
