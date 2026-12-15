/* eslint-disable */
import * as types from './graphql';



/**
 * Map of all GraphQL operations in the project.
 *
 * This map has several performance disadvantages:
 * 1. It is not tree-shakeable, so it will include all operations in the project.
 * 2. It is not minifiable, so the string of a GraphQL query will be multiple times inside the bundle.
 * 3. It does not support dead code elimination, so it will add unused operations.
 *
 * Therefore it is highly recommended to use the babel or swc plugin for production.
 * Learn more about it here: https://the-guild.dev/graphql/codegen/plugins/presets/preset-client#reducing-bundle-size
 */
type Documents = {
    "\n  fragment ProductCardFields on Product {\n    id\n    slug\n    name\n    title\n    type\n    coverUrl\n    platform {\n      code\n      name\n      device\n    }\n    region {\n      code\n      name\n    }\n    retailPrice {\n      cents\n      currency\n    }\n    lowestPrice {\n      cents\n      currency\n    }\n    discountPercent\n    offerCount\n    inStock\n  }\n": typeof types.ProductCardFieldsFragmentDoc,
    "\n  query Homepage {\n    homepage {\n      __typename\n      ... on BannerCarouselBlock {\n        id\n        banners {\n          id\n          title\n          subtitle\n          imageUrl\n          ctaLabel\n          linkUrl\n        }\n      }\n      ... on CategoryGridBlock {\n        id\n        title\n        categories {\n          id\n          name\n          icon\n          linkUrl\n        }\n      }\n      ... on ProductRailBlock {\n        id\n        title\n        subtitle\n        viewAllUrl\n        products {\n          ...ProductCardFields\n        }\n      }\n    }\n  }\n": typeof types.HomepageDocument,
    "\n  query Store($filter: ProductFilter, $sort: ProductSort, $page: Int, $pageSize: Int) {\n    products(filter: $filter, sort: $sort, page: $page, pageSize: $pageSize) {\n      items {\n        ...ProductCardFields\n      }\n      total\n      page\n      pageSize\n      totalPages\n      didYouMean\n      facets {\n        platforms {\n          value\n          label\n          count\n        }\n        regions {\n          value\n          label\n          count\n        }\n        types {\n          value\n          label\n          count\n        }\n        priceRange {\n          min\n          max\n        }\n      }\n    }\n  }\n": typeof types.StoreDocument,
    "\n  query SearchSuggestions($query: String!, $limit: Int) {\n    searchSuggestions(query: $query, limit: $limit) {\n      total\n      didYouMean\n      products {\n        id\n        slug\n        title\n        coverUrl\n        lowestPrice {\n          cents\n          currency\n        }\n        discountPercent\n      }\n    }\n  }\n": typeof types.SearchSuggestionsDocument,
    "\n  query Product($slug: String!) {\n    product(slug: $slug) {\n      ...ProductCardFields\n      heroUrl\n      screenshots\n      description\n      developer\n      publisher\n      releaseDate\n      genres\n      metacritic\n      platform {\n        code\n        name\n        device\n        activation\n      }\n      region {\n        code\n        name\n        description\n      }\n      offers {\n        id\n        stock\n        discountPercent\n        price {\n          cents\n          currency\n        }\n        seller {\n          id\n          name\n          rating\n          reviewsCount\n          verified\n        }\n      }\n      otherVersions {\n        ...ProductCardFields\n      }\n    }\n  }\n": typeof types.ProductDocument,
    "\n  query Cart($items: [CartItemInput!]!) {\n    cart(items: $items) {\n      itemCount\n      hasProblems\n      total {\n        cents\n        currency\n      }\n      lines {\n        offerId\n        quantity\n        available\n        problem\n        lineTotal {\n          cents\n          currency\n        }\n        offer {\n          id\n          price {\n            cents\n            currency\n          }\n          seller {\n            id\n            name\n            rating\n          }\n          product {\n            id\n            slug\n            title\n            coverUrl\n            retailPrice {\n              cents\n              currency\n            }\n          }\n        }\n      }\n    }\n  }\n": typeof types.CartDocument,
    "\n  fragment UserFields on User {\n    id\n    email\n    displayName\n    createdAt\n  }\n": typeof types.UserFieldsFragmentDoc,
    "\n  query Me {\n    me {\n      ...UserFields\n    }\n  }\n": typeof types.MeDocument,
    "\n  mutation Login($input: LoginInput!) {\n    login(input: $input) {\n      token\n      user {\n        ...UserFields\n      }\n    }\n  }\n": typeof types.LoginDocument,
    "\n  mutation Register($input: RegisterInput!) {\n    register(input: $input) {\n      token\n      user {\n        ...UserFields\n      }\n    }\n  }\n": typeof types.RegisterDocument,
    "\n  fragment OrderFields on Order {\n    id\n    status\n    createdAt\n    expiresAt\n    paidAt\n    total {\n      cents\n      currency\n    }\n    items {\n      id\n      productTitle\n      productSlug\n      coverUrl\n      sellerName\n      quantity\n      keys\n      unitPrice {\n        cents\n        currency\n      }\n    }\n    payments {\n      id\n      status\n      cardBrand\n      cardLast4\n      failureMessage\n      createdAt\n      amount {\n        cents\n        currency\n      }\n    }\n  }\n": typeof types.OrderFieldsFragmentDoc,
    "\n  mutation Checkout($input: CheckoutInput!) {\n    checkout(input: $input) {\n      ...OrderFields\n    }\n  }\n": typeof types.CheckoutDocument,
    "\n  query Order($id: ID!) {\n    order(id: $id) {\n      ...OrderFields\n    }\n  }\n": typeof types.OrderDocument,
    "\n  query MyOrders {\n    myOrders {\n      ...OrderFields\n    }\n  }\n": typeof types.MyOrdersDocument,
    "\n  mutation PayOrder($input: PayOrderInput!) {\n    payOrder(input: $input) {\n      success\n      errorMessage\n      order {\n        ...OrderFields\n      }\n    }\n  }\n": typeof types.PayOrderDocument,
};
const documents: Documents = {
    "\n  fragment ProductCardFields on Product {\n    id\n    slug\n    name\n    title\n    type\n    coverUrl\n    platform {\n      code\n      name\n      device\n    }\n    region {\n      code\n      name\n    }\n    retailPrice {\n      cents\n      currency\n    }\n    lowestPrice {\n      cents\n      currency\n    }\n    discountPercent\n    offerCount\n    inStock\n  }\n": types.ProductCardFieldsFragmentDoc,
    "\n  query Homepage {\n    homepage {\n      __typename\n      ... on BannerCarouselBlock {\n        id\n        banners {\n          id\n          title\n          subtitle\n          imageUrl\n          ctaLabel\n          linkUrl\n        }\n      }\n      ... on CategoryGridBlock {\n        id\n        title\n        categories {\n          id\n          name\n          icon\n          linkUrl\n        }\n      }\n      ... on ProductRailBlock {\n        id\n        title\n        subtitle\n        viewAllUrl\n        products {\n          ...ProductCardFields\n        }\n      }\n    }\n  }\n": types.HomepageDocument,
    "\n  query Store($filter: ProductFilter, $sort: ProductSort, $page: Int, $pageSize: Int) {\n    products(filter: $filter, sort: $sort, page: $page, pageSize: $pageSize) {\n      items {\n        ...ProductCardFields\n      }\n      total\n      page\n      pageSize\n      totalPages\n      didYouMean\n      facets {\n        platforms {\n          value\n          label\n          count\n        }\n        regions {\n          value\n          label\n          count\n        }\n        types {\n          value\n          label\n          count\n        }\n        priceRange {\n          min\n          max\n        }\n      }\n    }\n  }\n": types.StoreDocument,
    "\n  query SearchSuggestions($query: String!, $limit: Int) {\n    searchSuggestions(query: $query, limit: $limit) {\n      total\n      didYouMean\n      products {\n        id\n        slug\n        title\n        coverUrl\n        lowestPrice {\n          cents\n          currency\n        }\n        discountPercent\n      }\n    }\n  }\n": types.SearchSuggestionsDocument,
    "\n  query Product($slug: String!) {\n    product(slug: $slug) {\n      ...ProductCardFields\n      heroUrl\n      screenshots\n      description\n      developer\n      publisher\n      releaseDate\n      genres\n      metacritic\n      platform {\n        code\n        name\n        device\n        activation\n      }\n      region {\n        code\n        name\n        description\n      }\n      offers {\n        id\n        stock\n        discountPercent\n        price {\n          cents\n          currency\n        }\n        seller {\n          id\n          name\n          rating\n          reviewsCount\n          verified\n        }\n      }\n      otherVersions {\n        ...ProductCardFields\n      }\n    }\n  }\n": types.ProductDocument,
    "\n  query Cart($items: [CartItemInput!]!) {\n    cart(items: $items) {\n      itemCount\n      hasProblems\n      total {\n        cents\n        currency\n      }\n      lines {\n        offerId\n        quantity\n        available\n        problem\n        lineTotal {\n          cents\n          currency\n        }\n        offer {\n          id\n          price {\n            cents\n            currency\n          }\n          seller {\n            id\n            name\n            rating\n          }\n          product {\n            id\n            slug\n            title\n            coverUrl\n            retailPrice {\n              cents\n              currency\n            }\n          }\n        }\n      }\n    }\n  }\n": types.CartDocument,
    "\n  fragment UserFields on User {\n    id\n    email\n    displayName\n    createdAt\n  }\n": types.UserFieldsFragmentDoc,
    "\n  query Me {\n    me {\n      ...UserFields\n    }\n  }\n": types.MeDocument,
    "\n  mutation Login($input: LoginInput!) {\n    login(input: $input) {\n      token\n      user {\n        ...UserFields\n      }\n    }\n  }\n": types.LoginDocument,
    "\n  mutation Register($input: RegisterInput!) {\n    register(input: $input) {\n      token\n      user {\n        ...UserFields\n      }\n    }\n  }\n": types.RegisterDocument,
    "\n  fragment OrderFields on Order {\n    id\n    status\n    createdAt\n    expiresAt\n    paidAt\n    total {\n      cents\n      currency\n    }\n    items {\n      id\n      productTitle\n      productSlug\n      coverUrl\n      sellerName\n      quantity\n      keys\n      unitPrice {\n        cents\n        currency\n      }\n    }\n    payments {\n      id\n      status\n      cardBrand\n      cardLast4\n      failureMessage\n      createdAt\n      amount {\n        cents\n        currency\n      }\n    }\n  }\n": types.OrderFieldsFragmentDoc,
    "\n  mutation Checkout($input: CheckoutInput!) {\n    checkout(input: $input) {\n      ...OrderFields\n    }\n  }\n": types.CheckoutDocument,
    "\n  query Order($id: ID!) {\n    order(id: $id) {\n      ...OrderFields\n    }\n  }\n": types.OrderDocument,
    "\n  query MyOrders {\n    myOrders {\n      ...OrderFields\n    }\n  }\n": types.MyOrdersDocument,
    "\n  mutation PayOrder($input: PayOrderInput!) {\n    payOrder(input: $input) {\n      success\n      errorMessage\n      order {\n        ...OrderFields\n      }\n    }\n  }\n": types.PayOrderDocument,
};

/**
 * The graphql function is used to parse GraphQL queries into a document that can be used by GraphQL clients.
 */
export function graphql(source: "\n  fragment ProductCardFields on Product {\n    id\n    slug\n    name\n    title\n    type\n    coverUrl\n    platform {\n      code\n      name\n      device\n    }\n    region {\n      code\n      name\n    }\n    retailPrice {\n      cents\n      currency\n    }\n    lowestPrice {\n      cents\n      currency\n    }\n    discountPercent\n    offerCount\n    inStock\n  }\n"): typeof import('./graphql').ProductCardFieldsFragmentDoc;
/**
 * The graphql function is used to parse GraphQL queries into a document that can be used by GraphQL clients.
 */
export function graphql(source: "\n  query Homepage {\n    homepage {\n      __typename\n      ... on BannerCarouselBlock {\n        id\n        banners {\n          id\n          title\n          subtitle\n          imageUrl\n          ctaLabel\n          linkUrl\n        }\n      }\n      ... on CategoryGridBlock {\n        id\n        title\n        categories {\n          id\n          name\n          icon\n          linkUrl\n        }\n      }\n      ... on ProductRailBlock {\n        id\n        title\n        subtitle\n        viewAllUrl\n        products {\n          ...ProductCardFields\n        }\n      }\n    }\n  }\n"): typeof import('./graphql').HomepageDocument;
/**
 * The graphql function is used to parse GraphQL queries into a document that can be used by GraphQL clients.
 */
export function graphql(source: "\n  query Store($filter: ProductFilter, $sort: ProductSort, $page: Int, $pageSize: Int) {\n    products(filter: $filter, sort: $sort, page: $page, pageSize: $pageSize) {\n      items {\n        ...ProductCardFields\n      }\n      total\n      page\n      pageSize\n      totalPages\n      didYouMean\n      facets {\n        platforms {\n          value\n          label\n          count\n        }\n        regions {\n          value\n          label\n          count\n        }\n        types {\n          value\n          label\n          count\n        }\n        priceRange {\n          min\n          max\n        }\n      }\n    }\n  }\n"): typeof import('./graphql').StoreDocument;
/**
 * The graphql function is used to parse GraphQL queries into a document that can be used by GraphQL clients.
 */
export function graphql(source: "\n  query SearchSuggestions($query: String!, $limit: Int) {\n    searchSuggestions(query: $query, limit: $limit) {\n      total\n      didYouMean\n      products {\n        id\n        slug\n        title\n        coverUrl\n        lowestPrice {\n          cents\n          currency\n        }\n        discountPercent\n      }\n    }\n  }\n"): typeof import('./graphql').SearchSuggestionsDocument;
/**
 * The graphql function is used to parse GraphQL queries into a document that can be used by GraphQL clients.
 */
export function graphql(source: "\n  query Product($slug: String!) {\n    product(slug: $slug) {\n      ...ProductCardFields\n      heroUrl\n      screenshots\n      description\n      developer\n      publisher\n      releaseDate\n      genres\n      metacritic\n      platform {\n        code\n        name\n        device\n        activation\n      }\n      region {\n        code\n        name\n        description\n      }\n      offers {\n        id\n        stock\n        discountPercent\n        price {\n          cents\n          currency\n        }\n        seller {\n          id\n          name\n          rating\n          reviewsCount\n          verified\n        }\n      }\n      otherVersions {\n        ...ProductCardFields\n      }\n    }\n  }\n"): typeof import('./graphql').ProductDocument;
/**
 * The graphql function is used to parse GraphQL queries into a document that can be used by GraphQL clients.
 */
export function graphql(source: "\n  query Cart($items: [CartItemInput!]!) {\n    cart(items: $items) {\n      itemCount\n      hasProblems\n      total {\n        cents\n        currency\n      }\n      lines {\n        offerId\n        quantity\n        available\n        problem\n        lineTotal {\n          cents\n          currency\n        }\n        offer {\n          id\n          price {\n            cents\n            currency\n          }\n          seller {\n            id\n            name\n            rating\n          }\n          product {\n            id\n            slug\n            title\n            coverUrl\n            retailPrice {\n              cents\n              currency\n            }\n          }\n        }\n      }\n    }\n  }\n"): typeof import('./graphql').CartDocument;
/**
 * The graphql function is used to parse GraphQL queries into a document that can be used by GraphQL clients.
 */
export function graphql(source: "\n  fragment UserFields on User {\n    id\n    email\n    displayName\n    createdAt\n  }\n"): typeof import('./graphql').UserFieldsFragmentDoc;
/**
 * The graphql function is used to parse GraphQL queries into a document that can be used by GraphQL clients.
 */
export function graphql(source: "\n  query Me {\n    me {\n      ...UserFields\n    }\n  }\n"): typeof import('./graphql').MeDocument;
/**
 * The graphql function is used to parse GraphQL queries into a document that can be used by GraphQL clients.
 */
export function graphql(source: "\n  mutation Login($input: LoginInput!) {\n    login(input: $input) {\n      token\n      user {\n        ...UserFields\n      }\n    }\n  }\n"): typeof import('./graphql').LoginDocument;
/**
 * The graphql function is used to parse GraphQL queries into a document that can be used by GraphQL clients.
 */
export function graphql(source: "\n  mutation Register($input: RegisterInput!) {\n    register(input: $input) {\n      token\n      user {\n        ...UserFields\n      }\n    }\n  }\n"): typeof import('./graphql').RegisterDocument;
/**
 * The graphql function is used to parse GraphQL queries into a document that can be used by GraphQL clients.
 */
export function graphql(source: "\n  fragment OrderFields on Order {\n    id\n    status\n    createdAt\n    expiresAt\n    paidAt\n    total {\n      cents\n      currency\n    }\n    items {\n      id\n      productTitle\n      productSlug\n      coverUrl\n      sellerName\n      quantity\n      keys\n      unitPrice {\n        cents\n        currency\n      }\n    }\n    payments {\n      id\n      status\n      cardBrand\n      cardLast4\n      failureMessage\n      createdAt\n      amount {\n        cents\n        currency\n      }\n    }\n  }\n"): typeof import('./graphql').OrderFieldsFragmentDoc;
/**
 * The graphql function is used to parse GraphQL queries into a document that can be used by GraphQL clients.
 */
export function graphql(source: "\n  mutation Checkout($input: CheckoutInput!) {\n    checkout(input: $input) {\n      ...OrderFields\n    }\n  }\n"): typeof import('./graphql').CheckoutDocument;
/**
 * The graphql function is used to parse GraphQL queries into a document that can be used by GraphQL clients.
 */
export function graphql(source: "\n  query Order($id: ID!) {\n    order(id: $id) {\n      ...OrderFields\n    }\n  }\n"): typeof import('./graphql').OrderDocument;
/**
 * The graphql function is used to parse GraphQL queries into a document that can be used by GraphQL clients.
 */
export function graphql(source: "\n  query MyOrders {\n    myOrders {\n      ...OrderFields\n    }\n  }\n"): typeof import('./graphql').MyOrdersDocument;
/**
 * The graphql function is used to parse GraphQL queries into a document that can be used by GraphQL clients.
 */
export function graphql(source: "\n  mutation PayOrder($input: PayOrderInput!) {\n    payOrder(input: $input) {\n      success\n      errorMessage\n      order {\n        ...OrderFields\n      }\n    }\n  }\n"): typeof import('./graphql').PayOrderDocument;


export function graphql(source: string) {
  return (documents as any)[source] ?? {};
}
