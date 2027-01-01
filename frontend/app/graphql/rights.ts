import { graphql } from '~/graphql/generated'

/** The rights table (admins only): which role has which right. */
export const permissionMatrixQuery = graphql(`
  query PermissionMatrix {
    permissionMatrix {
      system { right roles { key } }
      project { right roles { key } }
    }
  }
`)

/** The rights of the whole app, as the base and the app register them (the others hold within a project). */
export const systemRightsQuery = graphql(`
  query SystemRights {
    rights(scope: SYSTEM)
  }
`)
